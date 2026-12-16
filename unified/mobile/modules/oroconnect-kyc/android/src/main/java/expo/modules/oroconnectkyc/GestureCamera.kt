package expo.modules.oroconnectkyc

import android.Manifest
import android.content.pm.PackageManager
import android.os.SystemClock
import android.util.Size
import android.view.ViewGroup
import android.widget.Button
import android.widget.LinearLayout
import android.widget.TextView
import androidx.activity.ComponentActivity
import androidx.camera.core.CameraSelector
import androidx.camera.core.ImageAnalysis
import androidx.camera.core.ImageCapture
import androidx.camera.core.ImageCaptureException
import androidx.camera.core.Preview
import androidx.camera.lifecycle.ProcessCameraProvider
import androidx.camera.view.PreviewView
import androidx.core.content.ContextCompat
import com.google.mlkit.vision.common.InputImage
import com.google.mlkit.vision.face.FaceDetection
import com.google.mlkit.vision.face.FaceDetectorOptions
import java.util.concurrent.Executors
import java.util.concurrent.atomic.AtomicBoolean

/** No images, landmarks or credentials are saved/logged/emitted to JS. Exactly
 * one owned front camera precedes AWS. Cancellation/background is terminal.
 */
internal class GestureCamera(private val activity: ComponentActivity, private val request: KycCaptureRequest,
    private val onComplete: () -> Unit, private val onFailure: (String) -> Unit) {
    private val main = ContextCompat.getMainExecutor(activity)
    private val executor = Executors.newSingleThreadExecutor()
    private val detector = FaceDetection.getClient(FaceDetectorOptions.Builder()
        .setPerformanceMode(FaceDetectorOptions.PERFORMANCE_MODE_FAST)
        .setLandmarkMode(FaceDetectorOptions.LANDMARK_MODE_ALL)
        .setClassificationMode(FaceDetectorOptions.CLASSIFICATION_MODE_ALL).enableTracking().build())
    private var provider: ProcessCameraProvider? = null
    private var preview: Preview? = null
    private var analysis: ImageAnalysis? = null
    private var photograph: ImageCapture? = null
    @Volatile private var takingPhoto = false
    @Volatile private var closed = false
    private var released = false
    private val sequence = GestureSequence(SystemClock.elapsedRealtime(), 45000)
    private val hint = TextView(activity)

    private fun active() = !closed && !request.finished && KycCaptureMemory.request === request &&
        request.deadline > System.currentTimeMillis() / 1000
    private fun fail(code: String) { if (!closed) { close(); onFailure(code) } }
    @androidx.annotation.OptIn(androidx.camera.core.ExperimentalGetImage::class)
    fun start() {
        if (!active() || request.deadline - System.currentTimeMillis() / 1000 < 60 ||
            ContextCompat.checkSelfPermission(activity, Manifest.permission.CAMERA) != PackageManager.PERMISSION_GRANTED) {
            fail("gesture_permission_or_session_unavailable"); return
        }
        val root = LinearLayout(activity).apply { orientation = LinearLayout.VERTICAL; setPadding(24, 24, 24, 24) }
        val view = PreviewView(activity).apply { implementationMode = PreviewView.ImplementationMode.COMPATIBLE }
        hint.text = "Position one face in the center. Local gestures are not identity verification."
        root.addView(hint)
        root.addView(view, LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1f))
        root.addView(Button(activity).apply { text = "Cancel verification"; setOnClickListener { fail("cancelled") } })
        activity.setContentView(root)
        // Never extend server/session time, and never auto-start another attempt.
        view.postDelayed({ if (!closed) fail("gesture_timeout") }, 45000)
        val future = ProcessCameraProvider.getInstance(activity)
        future.addListener({
            if (!active()) { if (!closed) fail("gesture_session_expired"); return@addListener }
            try {
                val camera = future.get(); provider = camera
                if (!camera.hasCamera(CameraSelector.DEFAULT_FRONT_CAMERA)) { fail("front_camera_unavailable"); return@addListener }
                val p = Preview.Builder().build(); preview = p; p.setSurfaceProvider(view.surfaceProvider)
                @Suppress("DEPRECATION")
                val a = ImageAnalysis.Builder().setTargetResolution(Size(480, 640))
                    .setBackpressureStrategy(ImageAnalysis.STRATEGY_KEEP_ONLY_LATEST).build()
                analysis = a
                val still = if (request.localOnly) ImageCapture.Builder()
                    .setCaptureMode(ImageCapture.CAPTURE_MODE_MINIMIZE_LATENCY)
                    .setTargetResolution(Size(640, 480)).build() else null
                photograph = still
                a.setAnalyzer(executor) { frame ->
                    val frameClosed = AtomicBoolean(false)
                    val closeFrame = { if (frameClosed.compareAndSet(false, true)) frame.close() }
                    val media = frame.image
                    if (takingPhoto) { closeFrame(); return@setAnalyzer }
                    if (!active() || media == null) {
                        closeFrame(); main.execute { if (!closed) fail("gesture_session_or_frame_unavailable") }; return@setAnalyzer
                    }
                    try {
                        val rotation = frame.imageInfo.rotationDegrees
                        val width = if (rotation == 90 || rotation == 270) frame.height else frame.width
                        val height = if (rotation == 90 || rotation == 270) frame.width else frame.height
                        detector.process(InputImage.fromMediaImage(media, rotation))
                            .addOnSuccessListener(main) { faces ->
                                if (!active()) return@addOnSuccessListener
                                val f = faces.singleOrNull(); val b = f?.boundingBox
                                val result = sequence.observe(SystemClock.elapsedRealtime(), faces.size, f?.trackingId ?: -1,
                                    if (b == null) 0.0 else b.exactCenterX().toDouble() / width,
                                    if (b == null) 0.0 else b.exactCenterY().toDouble() / height,
                                    if (b == null) 0.0 else b.width().toDouble() / width,
                                    if (b == null) 0.0 else b.height().toDouble() / height,
                                    f?.headEulerAngleY?.toDouble() ?: Double.NaN,
                                    f?.headEulerAngleX?.toDouble() ?: Double.NaN,
                                    f?.headEulerAngleZ?.toDouble() ?: Double.NaN,
                                    f?.leftEyeOpenProbability?.toDouble(), f?.rightEyeOpenProbability?.toDouble())
                                if (sequence.complete()) {
                                    if (request.deadline - System.currentTimeMillis() / 1000 < 45) { fail("gesture_session_expired"); return@addOnSuccessListener }
                                    // Detection has finished using this frame. Release it BEFORE
                                    // unbinding CameraX and handing camera ownership to AWS.
                                    closeFrame()
                                    request.localGesturesCompleted = true
                                    if (request.localOnly) capturePhotograph()
                                    else if (close()) onComplete()
                                    else onFailure("gesture_camera_release_unconfirmed")
                                } else if (result == "expired_or_cancelled") fail("gesture_timeout")
                                else hint.text = guidance(result)
                            }
                            .addOnFailureListener(main) { if (active()) fail("gesture_detector_unavailable") }
                            .addOnCompleteListener(main) { closeFrame() }
                    } catch (_: Exception) { closeFrame(); main.execute { if (active()) fail("gesture_camera_error") } }
                }
                if (still == null) camera.bindToLifecycle(activity, CameraSelector.DEFAULT_FRONT_CAMERA, p, a)
                else camera.bindToLifecycle(activity, CameraSelector.DEFAULT_FRONT_CAMERA, p, a, still)
            } catch (_: Exception) { fail("gesture_camera_unavailable") }
        }, main)
    }
    private fun capturePhotograph() {
        if (!active() || takingPhoto || !request.localOnly || !request.localGesturesCompleted) return
        takingPhoto = true
        try {
            val file = LocalCaptureFiles.create(activity); request.localFile = file
            val camera = photograph ?: throw IllegalStateException("photo_unavailable")
            camera.takePicture(ImageCapture.OutputFileOptions.Builder(file).build(), main,
                object : ImageCapture.OnImageSavedCallback {
                    override fun onImageSaved(output: ImageCapture.OutputFileResults) {
                        if (!active()) return
                        if (file.length() !in 1L..4000000L) { fail("local_photo_size"); return }
                        if (close()) onComplete() else onFailure("gesture_camera_release_unconfirmed")
                    }
                    override fun onError(exception: ImageCaptureException) { fail("local_photo_unconfirmed") }
                })
        } catch (_: Exception) { fail("local_photo_unavailable") }
    }
    private fun guidance(result: String): String {
        if (result == "one_face_only") return "Only one person may be in the frame. Start with your face centered."
        if (result == "face_required" || result == "position_face") return "Center your face, keep it fully visible, and hold the phone upright."
        return when (sequence.step()) {
            GestureSequence.Step.POSITION -> "Look straight at the camera."
            GestureSequence.Step.LEFT -> "Slowly turn your head to YOUR left."
            GestureSequence.Step.CENTER_AFTER_LEFT -> "Look straight at the camera again."
            GestureSequence.Step.RIGHT -> "Slowly turn your head to YOUR right."
            GestureSequence.Step.CENTER_FOR_BLINK -> "Look straight ahead with both eyes open."
            GestureSequence.Step.CLOSE_EYES -> "Blink both eyes, then open them."
            GestureSequence.Step.OPEN_EYES -> "Open both eyes and look at the camera."
            else -> if (request.localOnly) "Hold still for the private selfie photograph." else "Continue to genuine AWS liveness verification."
        }
    }
    fun close(): Boolean {
        if (closed) return released
        closed = true; sequence.cancel()
        analysis?.clearAnalyzer()
        val owned = listOfNotNull(preview, analysis, photograph).toTypedArray()
        released = try { if (owned.isNotEmpty()) provider?.unbind(*owned); true } catch (_: Exception) { false }
        try { detector.close() } catch (_: Exception) { released = false } finally { executor.shutdown() }
        preview = null; analysis = null; photograph = null; provider = null
        return released
    }
}

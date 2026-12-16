package expo.modules.oroconnectkyc

import android.os.Bundle
import android.view.WindowManager
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.compose.material3.MaterialTheme
import com.amplifyframework.auth.AWSCredentials
import com.amplifyframework.auth.AWSCredentialsProvider
import com.amplifyframework.auth.AuthException
import com.amplifyframework.core.Consumer
import com.amplifyframework.ui.liveness.ui.FaceLivenessDetector

/** Private native capture Activity. ML Kit camera interaction precedes Amplify's
 * separate genuine challenge/PAD protocol. Local gestures never confer approval.
 * Destroy/background is terminal. Process recreation never restores credentials.
 */
class KycCaptureActivity : ComponentActivity() {
    private var request: KycCaptureRequest? = null
    private var gestures: GestureCamera? = null
    override fun onCreate(savedInstanceState: Bundle?) {
        window.addFlags(WindowManager.LayoutParams.FLAG_SECURE)
        super.onCreate(savedInstanceState)
        val local = KycCaptureMemory.request
        if (savedInstanceState != null || local == null || intent.getStringExtra("handle") != KycCaptureMemory.handle ||
            !kycBuildAdmitted(this) || local.deadline <= System.currentTimeMillis() / 1000) {
            KycCaptureMemory.retire("interrupted"); finish(); return
        }
        request = local; local.activity = this
        try {
            gestures = GestureCamera(this, local, {
                if (local.localOnly) retireOwned(local, "local_capture_complete") else startAws(local)
            }, { code -> retireOwned(local, code) })
            gestures?.start()
        } catch (_: Exception) {
            gestures?.close(); gestures = null; retireOwned(local, "gesture_camera_unavailable")
        }
    }
    private fun retireOwned(local: KycCaptureRequest, code: String) {
        // A late detector/provider callback must not retire another attempt.
        if (KycCaptureMemory.request === local) KycCaptureMemory.retire(code)
    }
    private fun startAws(local: KycCaptureRequest) {
        if (local.localOnly || local.finished || KycCaptureMemory.request !== local || !local.localGesturesCompleted ||
            local.deadline <= System.currentTimeMillis() / 1000) {
            retireOwned(local, "interrupted"); return
        }
        gestures = null
        val provider = object : AWSCredentialsProvider<AWSCredentials> {
            override fun fetchAWSCredentials(onSuccess: Consumer<AWSCredentials>, onError: Consumer<AuthException>) {
                val credentials = local.credentials
                if (credentials == null || local.finished || KycCaptureMemory.request !== local || local.deadline <= System.currentTimeMillis() / 1000)
                    onError.accept(AuthException("Capture session unavailable", "Reconcile the pending verification"))
                else onSuccess.accept(credentials)
            }
        }
        setContent {
            MaterialTheme {
                FaceLivenessDetector(sessionId = local.session, region = local.region,
                    credentialsProvider = provider, disableStartView = false,
                    onComplete = { if (local.localGesturesCompleted) retireOwned(local, "capture_complete")
                        else retireOwned(local, "gesture_incomplete") },
                    onError = { retireOwned(local, "provider_error") })
            }
        }
    }
    override fun onStop() {
        gestures?.close(); gestures = null
        request?.let { if (!it.finished) retireOwned(it, "interrupted") }
        super.onStop()
    }
    override fun onDestroy() {
        gestures?.close(); gestures = null
        request?.let { if (!it.finished) retireOwned(it, "interrupted") }
        request = null; super.onDestroy()
    }
    @Deprecated("Cancellation is terminal, no automatic restart")
    override fun onBackPressed() { request?.let { retireOwned(it, "cancelled") }; finish() }
}

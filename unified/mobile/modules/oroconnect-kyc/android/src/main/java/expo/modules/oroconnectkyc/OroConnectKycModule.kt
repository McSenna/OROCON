package expo.modules.oroconnectkyc

import android.Manifest
import android.content.Intent
import android.content.pm.ApplicationInfo
import android.content.pm.PackageManager
import android.os.Handler
import android.os.Looper
import androidx.core.content.ContextCompat
import com.amplifyframework.auth.AWSCredentials
import expo.modules.kotlin.Promise
import expo.modules.kotlin.functions.Queues
import expo.modules.kotlin.modules.Module
import expo.modules.kotlin.modules.ModuleDefinition
import java.util.UUID

/** Both the bridge and its private Activity use the SAME package/debug/signer/
 * release-pin admission. The Activity must not reject an admitted official app,
 * nor may a development package acquire official credentials by changing JS.
 */
internal fun kycBuildAdmitted(activity: android.app.Activity): Boolean {
    val debug = activity.applicationInfo.flags and ApplicationInfo.FLAG_DEBUGGABLE != 0
    if (activity.packageName == "com.oroconnect.mobile.kycdev") return debug
    if (activity.packageName != "com.oroconnect.mobile" || debug) return false
    return try {
        val metadata = activity.packageManager.getApplicationInfo(activity.packageName, PackageManager.GET_META_DATA).metaData
        val pin = metadata?.getString("oroconnect.registration.releasePin") ?: ""
        val signatures = if (android.os.Build.VERSION.SDK_INT >= 28)
            activity.packageManager.getPackageInfo(activity.packageName, PackageManager.GET_SIGNING_CERTIFICATES).signingInfo?.apkContentsSigners
        else {
            @Suppress("DEPRECATION")
            val legacySignatures = activity.packageManager.getPackageInfo(activity.packageName, PackageManager.GET_SIGNATURES).signatures
            legacySignatures
        }
        val certificate = signatures?.singleOrNull()?.toByteArray()
        Regex("[a-f0-9]{64}").matches(pin) && certificate != null &&
            java.security.MessageDigest.getInstance("SHA-256").digest(certificate).joinToString("") { byte -> "%02x".format(byte.toInt() and 255) } ==
            "f5c37a86f8ffcecaea4395f8d5c22bcaa36335e836dad3f7a39562f576bae28b"
    } catch (_: Exception) { false }
}

// Secrets stay only in this process. No credentials/session IDs in Intent extras,
// savedInstanceState, logs, AsyncStorage, files or public native events.
internal class KycCaptureRequest(val session: String, val region: String,
    val deadline: Long, var credentials: AWSCredentials?, val promise: Promise, val localOnly: Boolean = false) {
    var finished = false
    var localGesturesCompleted = false // UX interaction only; never server identity/PAD evidence.
    var activity: KycCaptureActivity? = null
    var localFile: java.io.File? = null
    fun complete(status: String) {
        if (finished) return
        finished = true
        credentials = null
        val file = localFile
        val complete = status == "local_capture_complete" && localOnly && localGesturesCompleted &&
            file != null && file.isFile && file.length() in 1L..4000000L
        if (complete) {
            promise.resolve(mapOf("status" to status, "uri" to android.net.Uri.fromFile(file).toString(),
                "gesture_detection" to "completed_guidance_only"))
        } else {
            if (file != null) LocalCaptureFiles.discard(android.net.Uri.fromFile(file).toString())
            promise.resolve(mapOf("status" to if (status == "local_capture_complete") "local_capture_unconfirmed" else status))
        } // Completion/gestures are NEVER a PAD or identity verdict.
        localFile = null
        activity?.finish()
        activity = null
    }
}
internal object KycCaptureMemory {
    var handle: String? = null
    var request: KycCaptureRequest? = null
    val consumed = mutableSetOf<String>()
    fun retire(status: String) {
        if (Looper.myLooper() != Looper.getMainLooper()) {
            Handler(Looper.getMainLooper()).post { retire(status) }
            return
        }
        request?.complete(status); request = null; handle = null
    }
}

class OroConnectKycModule : Module() {
    private val sensitiveWindow = SensitiveWindow()
    override fun definition() = ModuleDefinition {
        Name("OroConnectKyc")
        AsyncFunction("protectScreen") {
            val activity = appContext.currentActivity ?: throw IllegalStateException("SCREEN_PROTECTION_UNAVAILABLE")
            sensitiveWindow.acquire(activity)
        }.runOnQueue(Queues.MAIN)
        AsyncFunction("releaseScreen") { token: String -> sensitiveWindow.release(token) }.runOnQueue(Queues.MAIN)
        AsyncFunction("printPaymentPdf") { encoded: String ->
            val activity = appContext.currentActivity ?: throw IllegalStateException("PAYMENT_PRINT_UNAVAILABLE")
            PaymentPdfPrint.request(activity, encoded)
        }.runOnQueue(Queues.MAIN)
        OnActivityEntersForeground { appContext.currentActivity?.let { sensitiveWindow.attach(it) } }
        OnActivityDestroys { sensitiveWindow.detach() }
        AsyncFunction("capture") { input: Map<String, Any>, promise: Promise ->
            val activity = appContext.currentActivity
            if (activity == null || !kycBuildAdmitted(activity)) {
                promise.reject("KYC_NATIVE_DISABLED", "Dedicated authorized development build required", null)
                return@AsyncFunction
            }
            if (KycCaptureMemory.request != null) {
                promise.reject("KYC_NATIVE_BUSY", "Capture already reserved", null); return@AsyncFunction
            }
            if (ContextCompat.checkSelfPermission(activity, Manifest.permission.CAMERA) != PackageManager.PERMISSION_GRANTED) {
                promise.reject("KYC_CAMERA_PERMISSION_REQUIRED", "Camera permission required", null); return@AsyncFunction
            }
            try {
                check(input.keys == setOf("session_id", "region", "expires_at", "credentials"))
                val session = input["session_id"] as String
                check(Regex("[a-f0-9]{8}(-[a-f0-9]{4}){3}-[a-f0-9]{12}").matches(session))
                val region = input["region"] as String
                check(Regex("[a-z]{2}-[a-z]+-[1-9]").matches(region))
                val expires = (input["expires_at"] as Number).toLong()
                val now = System.currentTimeMillis() / 1000
                check(expires > now && expires - now <= 180 && !KycCaptureMemory.consumed.contains(session))
                @Suppress("UNCHECKED_CAST")
                val credentials = input["credentials"] as Map<String, Any>
                check(credentials.keys == setOf("access_key_id", "secret_access_key", "session_token", "expires_at"))
                val access = credentials["access_key_id"] as String
                val secret = credentials["secret_access_key"] as String
                val token = credentials["session_token"] as String
                val credentialExpiry = (credentials["expires_at"] as Number).toLong()
                check(access.startsWith("ASIA") && access.length in 16..128 && secret.length == 40 && token.length in 1..4096 && credentialExpiry > expires)
                val temporary = AWSCredentials.createAWSCredentials(access, secret, token, credentialExpiry)
                check(temporary != null)
                KycCaptureMemory.consumed.add(session)
                val handle = UUID.randomUUID().toString()
                val request = KycCaptureRequest(session, region, expires, temporary, promise)
                KycCaptureMemory.handle = handle; KycCaptureMemory.request = request
                activity.startActivity(Intent(activity, KycCaptureActivity::class.java).putExtra("handle", handle))
                Handler(Looper.getMainLooper()).postDelayed({
                    if (KycCaptureMemory.request === request) KycCaptureMemory.retire("expired")
                }, (expires - now) * 1000)
            } catch (_: Exception) {
                if (KycCaptureMemory.request != null) KycCaptureMemory.retire("interrupted")
                else promise.reject("KYC_NATIVE_INPUT_INVALID", "Capture unavailable; reconcile server session", null)
            }
        }.runOnQueue(Queues.MAIN)
        AsyncFunction("captureLocal") { input: Map<String, Any>, promise: Promise ->
            val activity = appContext.currentActivity
            if (activity == null || !kycBuildAdmitted(activity) || KycCaptureMemory.request != null ||
                ContextCompat.checkSelfPermission(activity, Manifest.permission.CAMERA) != PackageManager.PERMISSION_GRANTED) {
                promise.reject("LOCAL_CAPTURE_DISABLED", "Authorized private capture unavailable", null)
                return@AsyncFunction
            }
            try {
                check(input.keys == setOf("attempt_id", "challenge_nonce", "expires_at"))
                val attempt = input["attempt_id"] as String
                check(Regex("[a-f0-9]{32}").matches(attempt))
                check(Regex("[a-f0-9]{64}").matches(input["challenge_nonce"] as String))
                val expires = (input["expires_at"] as Number).toLong()
                val now = System.currentTimeMillis() / 1000
                check(expires > now && expires - now <= 180 && KycCaptureMemory.consumed.size < 256 &&
                    !KycCaptureMemory.consumed.contains("local:" + attempt))
                KycCaptureMemory.consumed.add("local:" + attempt)
                KycCaptureMemory.handle = UUID.randomUUID().toString()
                val request = KycCaptureRequest(attempt, "", expires, null, promise, localOnly = true)
                KycCaptureMemory.request = request
                activity.startActivity(Intent(activity, KycCaptureActivity::class.java).putExtra("handle", KycCaptureMemory.handle))
                Handler(Looper.getMainLooper()).postDelayed({
                    if (KycCaptureMemory.request === request) KycCaptureMemory.retire("expired")
                }, (expires - now) * 1000)
            } catch (_: Exception) {
                if (KycCaptureMemory.request != null) KycCaptureMemory.retire("interrupted")
                else promise.reject("LOCAL_CAPTURE_INVALID", "Reconcile capture state", null)
            }
        }.runOnQueue(Queues.MAIN)
        AsyncFunction("discardLocalCapture") { uri: String -> LocalCaptureFiles.discard(uri) }.runOnQueue(Queues.MAIN)
        AsyncFunction("cancel") { KycCaptureMemory.retire("cancelled") }.runOnQueue(Queues.MAIN)
        OnDestroy { Handler(Looper.getMainLooper()).post { sensitiveWindow.destroy(); KycCaptureMemory.retire("interrupted"); LocalCaptureFiles.clearOwned() } }
    }
}

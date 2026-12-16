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

// Secrets stay only in this process. No credentials/session IDs in Intent extras,
// savedInstanceState, logs, AsyncStorage, files or public native events.
internal class KycCaptureRequest(val session: String, val region: String,
    val deadline: Long, var credentials: AWSCredentials?, val promise: Promise) {
    var finished = false
    var activity: KycCaptureActivity? = null
    fun complete(status: String) {
        if (finished) return
        finished = true
        credentials = null
        promise.resolve(mapOf("status" to status)) // Completion is NOT a PAD verdict.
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
    override fun definition() = ModuleDefinition {
        Name("OroConnectKyc")
        AsyncFunction("capture") { input: Map<String, Any>, promise: Promise ->
            val activity = appContext.currentActivity
            if (activity == null || activity.packageName != "com.oroconnect.mobile.kycdev" ||
                activity.applicationInfo.flags and ApplicationInfo.FLAG_DEBUGGABLE == 0) {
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
        AsyncFunction("cancel") { KycCaptureMemory.retire("cancelled") }.runOnQueue(Queues.MAIN)
        OnDestroy { Handler(Looper.getMainLooper()).post { KycCaptureMemory.retire("interrupted") } }
    }
}

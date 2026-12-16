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

/** Private native capture Activity. Amplify owns real camera/challenge/PAD protocol;
 * no custom gesture buttons, still-image substitutes, local scores or approval.
 * Destroy/background is terminal. Process recreation never restores credentials.
 */
class KycCaptureActivity : ComponentActivity() {
    private var request: KycCaptureRequest? = null
    override fun onCreate(savedInstanceState: Bundle?) {
        window.addFlags(WindowManager.LayoutParams.FLAG_SECURE)
        super.onCreate(savedInstanceState)
        val local = KycCaptureMemory.request
        if (savedInstanceState != null || local == null || intent.getStringExtra("handle") != KycCaptureMemory.handle ||
            packageName != "com.oroconnect.mobile.kycdev" || local.deadline <= System.currentTimeMillis() / 1000) {
            KycCaptureMemory.retire("interrupted"); finish(); return
        }
        request = local; local.activity = this
        val provider = object : AWSCredentialsProvider<AWSCredentials> {
            override fun fetchAWSCredentials(onSuccess: Consumer<AWSCredentials>, onError: Consumer<AuthException>) {
                val credentials = local.credentials
                if (credentials == null || local.finished || local.deadline <= System.currentTimeMillis() / 1000)
                    onError.accept(AuthException("Capture session unavailable", "Reconcile the pending verification"))
                else onSuccess.accept(credentials)
            }
        }
        setContent {
            MaterialTheme {
                FaceLivenessDetector(sessionId = local.session, region = local.region,
                    credentialsProvider = provider, disableStartView = false,
                    onComplete = { KycCaptureMemory.retire("capture_complete") },
                    onError = { KycCaptureMemory.retire("provider_error") })
            }
        }
    }
    override fun onStop() {
        if (request?.finished == false) KycCaptureMemory.retire("interrupted")
        super.onStop()
    }
    override fun onDestroy() {
        if (request?.finished == false) KycCaptureMemory.retire("interrupted")
        request = null; super.onDestroy()
    }
    @Deprecated("Cancellation is terminal, no automatic restart")
    override fun onBackPressed() { KycCaptureMemory.retire("cancelled"); finish() }
}

package expo.modules.oroconnectkyc

import android.app.Activity
import android.net.Uri
import java.io.File

/** Only exact exclusive native-owned files. Never gallery/user-supplied paths.
 * Cache survives abrupt process death: documented physical cleanup gate remains. */
internal object LocalCaptureFiles {
    private val owned = mutableMapOf<String, File>()
    fun create(activity: Activity): File {
        check(owned.isEmpty()) // No silent deletion or parallel image job.
        val directory = File(activity.cacheDir, "oroconnect-local-kyc")
        check((directory.isDirectory || directory.mkdir()) && directory.canonicalFile == directory.absoluteFile)
        // Unknown/crash leftovers stop capture for explicit reconciliation.
        check(directory.listFiles()?.isEmpty() == true)
        val file = File.createTempFile("local_", ".jpg", directory)
        val uri = Uri.fromFile(file).toString()
        owned[uri] = file
        try {
            check(file.setReadable(false, false) && file.setWritable(false, false) &&
                file.setReadable(true, true) && file.setWritable(true, true))
        } catch (error: Exception) { discard(uri); throw error }
        return file
    }
    fun discard(uri: String): Boolean {
        val file = owned[uri] ?: return false
        if (file.canonicalFile != file.absoluteFile || Uri.fromFile(file).toString() != uri) return false
        if (file.exists() && !file.delete()) return false
        owned.remove(uri)
        return true
    }
    fun clearOwned() { owned.keys.toList().forEach { discard(it) } }
}

package expo.modules.oroconnectkyc

import android.app.Activity
import android.view.Window
import android.view.WindowManager
import java.lang.ref.WeakReference
import java.util.UUID
import java.util.WeakHashMap

/** Main-thread leases; never clear another owner's pre-existing secure flag. */
internal class SensitiveWindow {
    private val leases = mutableSetOf<String>()
    private var window: WeakReference<Window>? = null
    // Baselines survive activity detach/reattach. Otherwise our own FLAG_SECURE
    // would be mistaken for somebody else's flag after a background transition.
    private val baseline = WeakHashMap<Window, Boolean>()

    fun attach(activity: Activity) {
        val next = activity.window
        if (window?.get() === next && baseline.containsKey(next)) return
        detach()
        if (leases.isEmpty()) restore()
        window = WeakReference(next)
        if (!baseline.containsKey(next)) baseline[next] = next.attributes.flags and WindowManager.LayoutParams.FLAG_SECURE != 0
        if (leases.isNotEmpty()) next.addFlags(WindowManager.LayoutParams.FLAG_SECURE)
    }
    fun acquire(activity: Activity): String {
        check(leases.size < 64)
        attach(activity)
        val token = UUID.randomUUID().toString()
        leases.add(token)
        activity.window.addFlags(WindowManager.LayoutParams.FLAG_SECURE)
        return token
    }
    fun release(token: String) {
        if (!leases.remove(token)) return // idempotent cleanup
        if (leases.isEmpty()) restore()
    }
    fun detach() {
        // Preserve protection while the Android task takes its background snapshot.
        // Destroyed windows need no mutation. A replacement window is reattached on resume.
        window = null
    }
    fun destroy() {
        leases.clear()
        restore()
        detach()
    }
    private fun restore() {
        // Strong snapshot only during cleanup, never retain a destroyed Activity.
        baseline.entries.toList().forEach { (ownedWindow, wasSecure) ->
            if (!wasSecure) ownedWindow.clearFlags(WindowManager.LayoutParams.FLAG_SECURE)
        }
        baseline.clear()
    }
}

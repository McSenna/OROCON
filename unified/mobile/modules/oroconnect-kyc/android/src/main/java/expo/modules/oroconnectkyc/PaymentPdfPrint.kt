package expo.modules.oroconnectkyc

import android.app.Activity
import android.content.Context
import android.os.Bundle
import android.os.CancellationSignal
import android.os.ParcelFileDescriptor
import android.print.PageRange
import android.print.PrintAttributes
import android.print.PrintDocumentAdapter
import android.print.PrintDocumentInfo
import android.print.PrintManager
import android.util.Base64
import java.io.FileOutputStream

/** Explicit user export of an owned server PDF. No network, cookies, IDs, file
 * paths or third-party credentials in this bridge. No temporary file retained.
 * Requesting a system print/save dialog is NOT proof of print/save completion.
 */
internal object PaymentPdfPrint {
    fun request(activity: Activity, encoded: String): Map<String, String> {
        check(encoded.length in 136..1398104)
        val bytes = Base64.decode(encoded, Base64.NO_WRAP)
        check(bytes.size in 100..1048576 && bytes.take(5).toByteArray().toString(Charsets.US_ASCII) == "%PDF-")
        val manager = activity.getSystemService(Context.PRINT_SERVICE) as? PrintManager
            ?: throw IllegalStateException("PAYMENT_PRINT_UNAVAILABLE")
        val adapter = object : PrintDocumentAdapter() {
            override fun onLayout(old: PrintAttributes?, next: PrintAttributes?, signal: CancellationSignal,
                callback: LayoutResultCallback, extras: Bundle?) {
                if (signal.isCanceled) callback.onLayoutCancelled()
                else callback.onLayoutFinished(PrintDocumentInfo.Builder("oroconnect-payment-record.pdf")
                    .setContentType(PrintDocumentInfo.CONTENT_TYPE_DOCUMENT)
                    .setPageCount(PrintDocumentInfo.PAGE_COUNT_UNKNOWN).build(), old != next)
            }
            override fun onWrite(pages: Array<out PageRange>, destination: ParcelFileDescriptor,
                signal: CancellationSignal, callback: WriteResultCallback) {
                if (signal.isCanceled) { callback.onWriteCancelled(); return }
                signal.setOnCancelListener { runCatching { destination.close() } }
                Thread({
                    try {
                        FileOutputStream(destination.fileDescriptor).use { output ->
                            var offset = 0
                            while (offset < bytes.size && !signal.isCanceled) {
                                val count = minOf(8192, bytes.size - offset)
                                output.write(bytes, offset, count); offset += count
                            }
                            output.flush()
                        }
                        if (signal.isCanceled) callback.onWriteCancelled()
                        else callback.onWriteFinished(arrayOf(PageRange.ALL_PAGES))
                    } catch (_: Exception) {
                        if (signal.isCanceled) callback.onWriteCancelled()
                        else callback.onWriteFailed("Payment export unavailable")
                    } finally { signal.setOnCancelListener(null) }
                }, "OroConnectPaymentExport").apply { isDaemon = true; start() }
            }
            override fun onFinish() { bytes.fill(0); super.onFinish() }
        }
        try { manager.print("OroConnect payment record", adapter, null) }
        catch (e: Exception) { bytes.fill(0); throw IllegalStateException("PAYMENT_PRINT_UNAVAILABLE") }
        return mapOf("status" to "dialog_requested_not_printed")
    }
}

package br.com.odsign.app.design

import android.app.Activity
import android.content.ActivityNotFoundException
import android.content.ClipData
import android.content.ClipDescription
import android.content.ClipboardManager
import android.content.Context
import android.content.Intent
import android.graphics.Bitmap
import android.graphics.ImageDecoder
import android.graphics.pdf.PdfRenderer
import android.net.Uri
import android.os.ParcelFileDescriptor
import android.os.PersistableBundle
import android.provider.OpenableColumns
import android.widget.Toast
import androidx.browser.customtabs.CustomTabColorSchemeParams
import androidx.browser.customtabs.CustomTabsClient
import androidx.browser.customtabs.CustomTabsIntent
import androidx.core.content.FileProvider
import androidx.core.net.toUri
import br.com.odsign.core.domain.FileNames
import br.com.odsign.core.domain.PlainText
import br.com.odsign.core.models.UploadFile
import com.google.android.play.core.review.ReviewManagerFactory
import java.io.ByteArrayOutputStream
import java.io.File

/** Página da web numa guia do navegador dentro do app (assinatura da própria pessoa, central de ajuda, termos). */
object WebPages {
    fun open(context: Context, url: String) {
        val tab = CustomTabsIntent.Builder()
            .setDefaultColorSchemeParams(CustomTabColorSchemeParams.Builder().setToolbarColor(0xFFFFFFFF.toInt()).build())
            .setShowTitle(true)
            .setUrlBarHidingEnabled(false)
            .setShareState(CustomTabsIntent.SHARE_STATE_OFF)
            .build()
        // Os endereços do ODSign também são do app (App Links): sem dizer que é no navegador, o sistema os devolveria para cá.
        val browser = CustomTabsClient.getPackageName(context, emptyList())
        if (browser != null) {
            tab.intent.setPackage(browser)
        } else {
            tab.intent.selector = Intent(Intent.ACTION_VIEW, "https:".toUri()).addCategory(Intent.CATEGORY_BROWSABLE)
        }
        try {
            tab.launchUrl(context, url.toUri())
        } catch (_: ActivityNotFoundException) {
            Toast.makeText(context, "Instale um navegador para abrir esta página.", Toast.LENGTH_LONG).show()
        }
    }
}

/** A página do ODSign no Google Play, no aplicativo da loja ou, sem ele, no navegador. */
object StorePage {
    private const val URL = "https://play.google.com/store/apps/details?id=br.com.odsign.app"

    fun open(context: Context) {
        try {
            context.startActivity(Intent(Intent.ACTION_VIEW, URL.toUri()).setPackage("com.android.vending"))
        } catch (_: ActivityNotFoundException) {
            WebPages.open(context, URL)
        }
    }
}

/** Arquivo temporário para a prévia ou para compartilhar, com um nome legível; sai do aparelho ao sair da conta e ao abrir o app. */
object TemporaryFiles {
    private fun folder(context: Context) = File(context.cacheDir, "shared")

    fun clear(context: Context) {
        folder(context).deleteRecursively()
    }

    fun write(context: Context, data: ByteArray, filename: String): File {
        val folder = folder(context).apply { mkdirs() }
        val file = File(folder, FileNames.onDisk(filename))
        file.writeBytes(data)
        return file
    }

    /** Compartilhar ou salvar um arquivo (documento assinado, original, pacote .zip) pelo seletor do Android. */
    fun share(context: Context, file: File) {
        val uri = FileProvider.getUriForFile(context, "${context.packageName}.files", file)
        val mime = UploadFile.mimeType(file.extension).takeIf { it != "application/octet-stream" }
            ?: if (file.extension.equals("zip", ignoreCase = true)) "application/zip" else "application/octet-stream"
        val send = Intent(Intent.ACTION_SEND).apply {
            type = mime
            putExtra(Intent.EXTRA_STREAM, uri)
            putExtra(Intent.EXTRA_TITLE, file.name)
            addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
        }
        context.startActivity(Intent.createChooser(send, file.name).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION))
    }
}

/** Copia uma chave ou códigos: marcado como sensível, o Android não mostra na tela o que foi copiado. */
object SecretClipboard {
    fun copy(context: Context, label: String, text: String) {
        val clip = ClipData.newPlainText(label, text)
        clip.description.extras = PersistableBundle().apply { putBoolean(ClipDescription.EXTRA_IS_SENSITIVE, true) }
        context.getSystemService(ClipboardManager::class.java)?.setPrimaryClip(clip)
    }
}

/** Arquivos que chegam ao app: seletor de arquivos, "Compartilhar"/"Abrir com" de outros apps, fotos e digitalização. */
object IncomingFiles {
    fun read(context: Context, uri: Uri, fallbackName: String? = null): UploadFile? = runCatching {
        val resolver = context.contentResolver
        val mime = resolver.getType(uri)
        var name: String? = null
        resolver.query(uri, arrayOf(OpenableColumns.DISPLAY_NAME), null, null, null)?.use { cursor ->
            if (cursor.moveToFirst()) name = cursor.getString(0)
        }
        val data = resolver.openInputStream(uri)?.use { it.readBytes() } ?: return null
        var filename = name ?: fallbackName ?: uri.lastPathSegment?.substringAfterLast('/') ?: "documento"
        if (!filename.contains('.')) {
            UploadFile.extension(mime)?.let { filename = "$filename.$it" }
        }
        val ext = filename.substringAfterLast('.', "").lowercase()
        val type = UploadFile.mimeType(ext).takeIf { it != "application/octet-stream" } ?: mime ?: "application/octet-stream"
        UploadFile(filename = PlainText.composed(filename), mimeType = type, data = data, pages = if (ext == "pdf") PdfPages.count(context, data) else null)
    }.getOrNull()

    /** Foto escolhida: JPEG de qualidade 85, já de pé (como o iPhone faz com as Fotos). */
    fun photo(context: Context, uri: Uri, filename: String): UploadFile? = runCatching {
        val bitmap = ImageDecoder.decodeBitmap(ImageDecoder.createSource(context.contentResolver, uri)) { decoder, _, _ ->
            decoder.allocator = ImageDecoder.ALLOCATOR_SOFTWARE
        }
        val out = ByteArrayOutputStream()
        bitmap.compress(Bitmap.CompressFormat.JPEG, 85, out)
        UploadFile(filename = filename, mimeType = "image/jpeg", data = out.toByteArray())
    }.getOrNull()
}

object PdfPages {
    fun count(context: Context, data: ByteArray): Int? = runCatching {
        val file = File.createTempFile("pages", ".pdf", context.cacheDir)
        try {
            file.writeBytes(data)
            ParcelFileDescriptor.open(file, ParcelFileDescriptor.MODE_READ_ONLY).use { descriptor ->
                PdfRenderer(descriptor).use { it.pageCount }
            }
        } finally {
            file.delete()
        }
    }.getOrNull()
}

/** Pedido de avaliação da Play Store (o Google decide se mostra; nunca atrapalha o uso). */
object StoreReview {
    fun request(activity: Activity) {
        val manager = ReviewManagerFactory.create(activity)
        manager.requestReviewFlow().addOnCompleteListener { request ->
            if (request.isSuccessful) {
                manager.launchReviewFlow(activity, request.result)
            }
        }
    }
}

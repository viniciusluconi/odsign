package br.com.odsign.app.features.root

import android.graphics.Bitmap
import android.graphics.pdf.PdfRenderer
import android.os.ParcelFileDescriptor
import androidx.activity.compose.BackHandler
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.gestures.rememberTransformableState
import androidx.compose.foundation.gestures.transformable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.MaterialTheme
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableFloatStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalConfiguration
import androidx.compose.ui.platform.LocalDensity
import androidx.core.graphics.createBitmap
import androidx.compose.ui.unit.dp
import br.com.odsign.app.PreviewDocument
import br.com.odsign.app.design.EmptyState
import br.com.odsign.app.design.LoadingView
import br.com.odsign.app.design.OdsIconButton
import br.com.odsign.app.design.OdsTopBar
import br.com.odsign.app.design.TemporaryFiles
import br.com.odsign.app.design.consumeTouches
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext

/** Prévia do documento (o Quick Look do iPhone): páginas do PDF sobre o contêiner neutro, com zoom de pinça e o compartilhar na barra do M3. */
@Composable
fun PdfViewer(document: PreviewDocument, onClose: () -> Unit) {
    val context = LocalContext.current
    val width = with(LocalDensity.current) { LocalConfiguration.current.screenWidthDp.dp.roundToPx().coerceIn(320, 1600) }
    var pages by remember(document.file) { mutableStateOf<List<Bitmap>?>(null) }
    var failed by remember(document.file) { mutableStateOf(false) }
    var scale by remember { mutableFloatStateOf(1f) }
    var offsetX by remember { mutableFloatStateOf(0f) }
    var offsetY by remember { mutableFloatStateOf(0f) }
    val transform = rememberTransformableState { zoom, pan, _ ->
        scale = (scale * zoom).coerceIn(1f, 4f)
        offsetX = if (scale == 1f) 0f else offsetX + pan.x
        offsetY = if (scale == 1f) 0f else offsetY + pan.y
    }

    LaunchedEffect(document.file) {
        val rendered = withContext(Dispatchers.IO) {
            runCatching {
                ParcelFileDescriptor.open(document.file, ParcelFileDescriptor.MODE_READ_ONLY).use { descriptor ->
                    PdfRenderer(descriptor).use { renderer ->
                        (0 until minOf(renderer.pageCount, 60)).map { index ->
                            renderer.openPage(index).use { page ->
                                val height = (width.toFloat() * page.height / page.width).toInt().coerceAtLeast(1)
                                createBitmap(width, height).also { bitmap ->
                                    bitmap.eraseColor(android.graphics.Color.WHITE)
                                    page.render(bitmap, null, null, PdfRenderer.Page.RENDER_MODE_FOR_DISPLAY)
                                }
                            }
                        }
                    }
                }
            }.getOrNull()
        }
        if (rendered == null) failed = true else pages = rendered
    }
    DisposableEffect(document.file) {
        onDispose { pages?.forEach { it.recycle() } }
    }
    BackHandler(onBack = onClose)

    Column(Modifier.fillMaxSize().background(MaterialTheme.colorScheme.surfaceContainer).consumeTouches()) {
        OdsTopBar(document.title, onClose, navigationIcon = "X", navigationLabel = "Fechar") {
            OdsIconButton("Share", "Compartilhar", { TemporaryFiles.share(context, document.file) })
        }
        val loaded = pages
        when {
            failed -> EmptyState("CircleAlert", "Não foi possível abrir o documento", "Compartilhe o arquivo para abrir em outro app.")
            loaded == null -> LoadingView()
            else -> Box(Modifier.fillMaxSize().transformable(transform)) {
                LazyColumn(
                    Modifier.fillMaxSize().graphicsLayer(scaleX = scale, scaleY = scale, translationX = offsetX, translationY = offsetY),
                    contentPadding = PaddingValues(12.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    items(loaded) { bitmap ->
                        Image(
                            bitmap.asImageBitmap(), contentDescription = null, contentScale = ContentScale.FillWidth,
                            modifier = Modifier.fillMaxWidth().aspectRatio(bitmap.width.toFloat() / bitmap.height).background(Color.White),
                        )
                    }
                }
            }
        }
    }
}

package br.com.odsign.app.ui.root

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
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyListState
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.derivedStateOf
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableFloatStateOf
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalConfiguration
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.core.graphics.createBitmap
import androidx.compose.ui.unit.dp
import br.com.odsign.app.PreviewDocument
import br.com.odsign.app.design.TemporaryFiles
import br.com.odsign.app.ui.components.Chip
import br.com.odsign.app.ui.components.Callout
import br.com.odsign.app.ui.components.EmptyState
import br.com.odsign.app.ui.components.LoadingView
import br.com.odsign.app.ui.components.OdsIconButton
import br.com.odsign.app.ui.components.consumeTouches
import br.com.odsign.app.ui.components.testTagged
import br.com.odsign.app.ui.shell.FocusBar
import br.com.odsign.app.ui.theme.Ods
import br.com.odsign.core.domain.PagePreview
import br.com.odsign.core.domain.Tone
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File

/** As páginas do documento na prévia (o PdfRenderer no app; um falso nos testes), usadas fora da thread principal. */
interface DocumentPages {
    val count: Int

    /** Desenha a página na largura pedida; nulo se ela não abre ou se a prévia já fechou. */
    fun draw(index: Int, width: Int): Bitmap?
    fun close()
}

/** O PdfRenderer abre uma página por vez: um desenho espera o outro. */
class PdfPagesFile(file: File) : DocumentPages {
    private val renderer = PdfRenderer(ParcelFileDescriptor.open(file, ParcelFileDescriptor.MODE_READ_ONLY))
    private var closed = false
    override val count = renderer.pageCount

    @Synchronized
    override fun draw(index: Int, width: Int): Bitmap? {
        if (closed) return null
        return runCatching {
            renderer.openPage(index).use { page ->
                val (w, h) = PagePreview.pixels(width, page.width, page.height)
                createBitmap(w, h).also { bitmap ->
                    bitmap.eraseColor(android.graphics.Color.WHITE)
                    page.render(bitmap, null, null, PdfRenderer.Page.RENDER_MODE_FOR_DISPLAY)
                }
            }
        }.getOrNull()
    }

    @Synchronized
    override fun close() {
        if (!closed) renderer.close()
        closed = true
    }
}

/**
 * Prévia do documento (o Quick Look do iPhone): todas as páginas do PDF sobre o contêiner neutro, desenhadas conforme a
 * pessoa rola, com o número da página, o zoom de pinça e o compartilhar na barra do M3.
 */
@Composable
fun PdfViewer(document: PreviewDocument, onClose: () -> Unit, open: (File) -> DocumentPages = ::PdfPagesFile) {
    val context = LocalContext.current
    val width = with(LocalDensity.current) { LocalConfiguration.current.screenWidthDp.dp.roundToPx().coerceIn(320, 1600) }
    var pages by remember(document.file) { mutableStateOf<DocumentPages?>(null) }
    var failed by remember(document.file) { mutableStateOf(false) }
    // A proporção das páginas já desenhadas: ao voltar a uma, ela tem o mesmo tamanho antes de redesenhar.
    val ratios = remember(document.file) { mutableStateMapOf<Int, Float>() }
    val list = rememberLazyListState()
    var scale by remember { mutableFloatStateOf(1f) }
    var offsetX by remember { mutableFloatStateOf(0f) }
    var offsetY by remember { mutableFloatStateOf(0f) }
    val transform = rememberTransformableState { zoom, pan, _ ->
        scale = (scale * zoom).coerceIn(1f, 4f)
        offsetX = if (scale == 1f) 0f else offsetX + pan.x
        offsetY = if (scale == 1f) 0f else offsetY + pan.y
    }

    LaunchedEffect(document.file) {
        val opened = withContext(Dispatchers.IO) { runCatching { open(document.file) }.getOrNull() }
        if (opened == null) failed = true else pages = opened
    }
    DisposableEffect(document.file) {
        // Fora da thread principal: fechar espera o desenho em curso.
        onDispose { pages?.let { CoroutineScope(Dispatchers.IO).launch { it.close() } } }
    }
    BackHandler(onBack = onClose)

    Column(Modifier.fillMaxSize().background(Ods.colors.surfaceContainer).consumeTouches()) {
        FocusBar(document.title, onClose, singleLine = true) {
            OdsIconButton("Share", "Compartilhar", { TemporaryFiles.share(context, document.file) })
        }
        val loaded = pages
        when {
            failed -> EmptyState("CircleAlert", "Não foi possível abrir o documento", "Compartilhe o arquivo para abrir em outro app.")
            loaded == null -> LoadingView()
            else -> Box(Modifier.fillMaxSize().transformable(transform)) {
                LazyColumn(
                    Modifier.fillMaxSize().graphicsLayer(scaleX = scale, scaleY = scale, translationX = offsetX, translationY = offsetY)
                        .testTagged("preview-pages"),
                    state = list,
                    contentPadding = PaddingValues(12.dp),
                    verticalArrangement = Arrangement.spacedBy(12.dp),
                ) {
                    items(loaded.count) { index -> DocumentPage(loaded, index, width, ratios) }
                }
                if (loaded.count > 1) PageNumber(list, loaded.count, Modifier.align(Alignment.BottomCenter).navigationBarsPadding().padding(16.dp))
            }
        }
    }
}

/** Uma página: desenhada ao entrar na tela e descartada ao sair, para um documento longo caber na memória. */
@Composable
private fun DocumentPage(pages: DocumentPages, index: Int, width: Int, ratios: MutableMap<Int, Float>) {
    var bitmap by remember { mutableStateOf<Bitmap?>(null) }
    var failed by remember { mutableStateOf(false) }
    LaunchedEffect(pages, index, width) {
        // Um desenho por vez: a página que já saiu da tela deixa a fila, e a que a pessoa está vendo não espera por ela.
        bitmap = withContext(drawing) { pages.draw(index, width) }?.also { ratios[index] = it.width.toFloat() / it.height }
        failed = bitmap == null
    }
    DisposableEffect(Unit) {
        onDispose { bitmap?.recycle() }
    }
    val ratio = (ratios[index] ?: ratios[0] ?: A4).coerceIn(0.02f, 50f)
    Box(
        Modifier.fillMaxWidth().aspectRatio(ratio).background(Color.White)
            .semantics { contentDescription = PagePreview.label(index, pages.count) },
    ) {
        val drawn = bitmap
        when {
            drawn != null -> Image(drawn.asImageBitmap(), contentDescription = null, contentScale = ContentScale.Fit, modifier = Modifier.fillMaxSize())
            // Uma folha em branco pareceria uma página vazia do contrato.
            failed -> Box(Modifier.fillMaxSize().background(Ods.colors.card), contentAlignment = Alignment.Center) {
                // Sem o ícone grande: com a letra no máximo, a frase cabe também na página deitada.
                Callout("Compartilhe o arquivo para abrir em outro app.", Modifier.padding(8.dp), tone = Tone.WARNING, title = "Esta página não abriu")
            }
            else -> LoadingView()
        }
    }
}

private val drawing = Dispatchers.IO.limitedParallelism(1)

/** O número da página no meio da tela; o leitor de tela já o tem em cada página. */
@Composable
private fun PageNumber(list: LazyListState, count: Int, modifier: Modifier) {
    val current by remember(list) {
        derivedStateOf {
            val info = list.layoutInfo
            val middle = (info.viewportStartOffset + info.viewportEndOffset) / 2
            info.visibleItemsInfo.lastOrNull { it.offset <= middle }?.index ?: 0
        }
    }
    Box(modifier.clearAndSetSemantics { }) { Chip(PagePreview.label(current, count), Tone.NEUTRAL) }
}

private const val A4 = 595f / 842f

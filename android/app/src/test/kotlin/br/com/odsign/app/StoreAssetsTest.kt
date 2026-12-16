package br.com.odsign.app

import android.app.Application
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.ui.test.onRoot
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import br.com.odsign.app.ui.theme.LightOdsColors
import br.com.odsign.app.ui.theme.OdsTheme
import com.github.takahirom.roborazzi.captureRoboImage
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith
import org.robolectric.RobolectricTestRunner
import org.robolectric.annotation.Config
import org.robolectric.annotation.GraphicsMode

/**
 * Imagens da página da Play Store, desenhadas com a marca do app (`android/metadata/imagens`): o ícone de 512 px (o
 * símbolo sobre branco, na proporção do ícone do iPhone) e a imagem de destaque de 1.024 × 500.
 */
@RunWith(RobolectricTestRunner::class)
@GraphicsMode(GraphicsMode.Mode.NATIVE)
@Config(sdk = [35], application = Application::class)
class StoreAssetsTest {
    @get:Rule
    val compose = createComposeRule()

    @Test
    @Config(qualifiers = "w512dp-h512dp-mdpi")
    fun icon() {
        compose.setContent {
            Box(Modifier.size(512.dp).background(Color.White), contentAlignment = Alignment.Center) {
                Image(painterResource(R.drawable.brand_symbol), contentDescription = null, modifier = Modifier.size(307.dp))
            }
        }
        compose.onRoot().captureRoboImage("../metadata/imagens/icone-512.png")
    }

    @Test
    @Config(qualifiers = "w1024dp-h500dp-mdpi")
    fun featureGraphic() {
        compose.setContent {
            OdsTheme {
                Box(Modifier.fillMaxSize().background(LightOdsColors.primaryContainer).padding(horizontal = 72.dp), contentAlignment = Alignment.CenterStart) {
                    Column(verticalArrangement = Arrangement.spacedBy(24.dp)) {
                        Image(painterResource(R.drawable.brand_logo_horizontal), contentDescription = null, modifier = Modifier.height(56.dp))
                        Text(
                            "Seus documentos assinados, onde você estiver",
                            style = MaterialTheme.typography.displayMedium.copy(fontSize = 52.sp, lineHeight = 60.sp),
                            color = LightOdsColors.onSurface,
                            modifier = Modifier.fillMaxWidth(0.82f),
                        )
                        Text(
                            "Envie para assinatura, acompanhe cada destinatário e compartilhe o documento assinado.",
                            style = MaterialTheme.typography.titleLarge,
                            color = LightOdsColors.onSurfaceVariant,
                            modifier = Modifier.fillMaxWidth(0.8f),
                        )
                    }
                }
            }
        }
        compose.onRoot().captureRoboImage("../metadata/imagens/destaque-1024x500.png")
    }
}

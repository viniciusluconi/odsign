package br.com.odsign.app.design

import androidx.compose.foundation.layout.size
import androidx.compose.material3.LocalContentColor
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import br.com.odsign.app.R

/**
 * Bootstrap Icons do catálogo (scripts/icons/build.mjs), com os nomes compartilhados com o app web e o iPhone, sempre
 * em contorno. O glifo do WhatsApp (marca de terceiro) mantém a cor de quem chama, como os outros.
 */
@Composable
fun Icon(name: String, modifier: Modifier = Modifier, size: Dp = 20.dp, tint: Color = LocalContentColor.current, contentDescription: String? = null) {
    androidx.compose.material3.Icon(
        painter = painterResource(iconCatalog[name] ?: R.drawable.ic_info),
        contentDescription = contentDescription,
        modifier = modifier.size(size),
        tint = tint,
    )
}

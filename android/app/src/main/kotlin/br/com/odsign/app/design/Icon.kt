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
 * Ícone do catálogo (scripts/icons/build.mjs): Material Symbols Outlined em vetores de 24 dp, com os nomes
 * compartilhados com o app web e o iPhone. 24 dp por padrão (barras e botões de ícone); 20 em listas, menus e botões,
 * 16/18 dentro de texto e selos, 48 em estados vazios. As marcas (WhatsApp, Apple) seguem no Bootstrap Icons.
 */
@Composable
fun Icon(name: String, modifier: Modifier = Modifier, size: Dp = 24.dp, tint: Color = LocalContentColor.current, contentDescription: String? = null) {
    androidx.compose.material3.Icon(
        painter = painterResource(iconCatalog[name] ?: R.drawable.ic_info),
        contentDescription = contentDescription,
        modifier = modifier.size(size),
        tint = tint,
    )
}

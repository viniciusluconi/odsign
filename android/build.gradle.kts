// ODSign para Android (docs/modulos/app-android.md). O núcleo (`core`) é Kotlin puro e roda os testes na JVM; o app
// (`app`) é Jetpack Compose com o design system do app do iPhone.
plugins {
    alias(libs.plugins.android.application) apply false
    alias(libs.plugins.kotlin.jvm) apply false
    alias(libs.plugins.kotlin.compose) apply false
    alias(libs.plugins.kotlin.serialization) apply false
    alias(libs.plugins.roborazzi) apply false
}

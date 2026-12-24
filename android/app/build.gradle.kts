import java.util.Properties

// App do Android (docs/modulos/app-android.md): Jetpack Compose com o design system do app do iPhone e o núcleo `core`.
plugins {
    alias(libs.plugins.android.application)
    alias(libs.plugins.kotlin.compose)
    alias(libs.plugins.roborazzi)
}

fun properties(name: String): Properties = Properties().apply {
    val file = rootProject.file(name)
    if (file.exists()) file.inputStream().use { load(it) }
}

// Chave de upload da Play Store (android/signing/, fora do git, como ios/signing): sem ela o release sai sem assinatura.
val signing = properties("signing/keystore.properties")
// Firebase (push): sem android/firebase.properties o app sai com o push desligado (integração nova nasce desligada).
val firebase = properties("firebase.properties")

android {
    namespace = "br.com.odsign.app"
    // A Compose 1.13 pede a API 37.1 para compilar (o alvo segue a 36, a exigida pela Play Store).
    compileSdk {
        version = release(37) {
            minorApiLevel = 1
        }
    }

    defaultConfig {
        applicationId = "br.com.odsign.app"
        minSdk = 28
        targetSdk = 36
        versionCode = 10
        versionName = "1.6.0"
        buildConfigField("String", "BASE_URL", "\"${providers.gradleProperty("odsign.baseUrl").getOrElse("https://app.odsign.com.br")}\"")
        buildConfigField("String", "FIREBASE_PROJECT_ID", "\"${firebase.getProperty("projectId", "")}\"")
        buildConfigField("String", "FIREBASE_APP_ID", "\"${firebase.getProperty("appId", "")}\"")
        buildConfigField("String", "FIREBASE_API_KEY", "\"${firebase.getProperty("apiKey", "")}\"")
        buildConfigField("String", "FIREBASE_SENDER_ID", "\"${firebase.getProperty("senderId", "")}\"")
        androidResources.localeFilters += listOf("pt-rBR")
    }

    signingConfigs {
        if (signing.getProperty("storeFile") != null) {
            create("upload") {
                storeFile = rootProject.file("signing/${signing.getProperty("storeFile")}")
                storePassword = signing.getProperty("storePassword")
                keyAlias = signing.getProperty("keyAlias")
                keyPassword = signing.getProperty("keyPassword")
            }
        }
    }

    buildTypes {
        release {
            isMinifyEnabled = true
            isShrinkResources = true
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
            signingConfig = signingConfigs.findByName("upload")
        }
        debug {
            applicationIdSuffix = ".debug"
        }
    }

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    buildFeatures {
        compose = true
        buildConfig = true
    }

    testOptions {
        unitTests {
            isIncludeAndroidResources = true
            all {
                it.maxHeapSize = "900m"
                it.jvmArgs("-XX:+UseSerialGC", "-XX:MaxMetaspaceSize=320m")
                it.systemProperty("robolectric.graphicsMode", "NATIVE")
                it.systemProperty("robolectric.pixelCopyRenderMode", "hardware")
                it.systemProperty("user.timezone", "America/Sao_Paulo")
            }
        }
    }

    packaging {
        resources {
            excludes += setOf("/META-INF/{AL2.0,LGPL2.1}", "/META-INF/LICENSE*", "DebugProbesKt.bin")
        }
    }
}

dependencies {
    implementation(project(":core"))
    implementation(libs.kotlinx.coroutines.android)
    implementation(platform(libs.compose.bom))
    implementation(libs.compose.ui)
    implementation(libs.compose.foundation)
    implementation(libs.compose.material3)
    implementation(libs.compose.ui.tooling.preview)
    implementation(libs.activity.compose)
    implementation(libs.lifecycle.runtime.compose)
    implementation(libs.lifecycle.process)
    implementation(libs.core.ktx)
    implementation(libs.browser)
    implementation(libs.biometric)
    implementation(libs.splashscreen)
    implementation(libs.document.scanner)
    implementation(libs.play.review)
    implementation(libs.firebase.messaging)
    // Continuar com o Google (Credential Manager): o ID token do cliente Web do ODSign, conferido pelo servidor.
    implementation(libs.credentials)
    implementation(libs.credentials.play.services.auth)
    implementation(libs.googleid)
    debugImplementation(libs.compose.ui.tooling)
    debugImplementation(libs.compose.ui.test.manifest)

    testImplementation(libs.junit)
    testImplementation(libs.kotlinx.coroutines.test)
    testImplementation(libs.robolectric)
    testImplementation(libs.roborazzi)
    testImplementation(libs.roborazzi.compose)
    testImplementation(platform(libs.compose.bom))
    testImplementation(libs.compose.ui.test.junit4)
    testImplementation(libs.androidx.test.junit)
}

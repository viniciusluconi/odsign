// Núcleo do app Android, igual ao ODSignCore do iPhone: modelos da API do app, cliente HTTP, PKCE, regras e textos,
// telefone igual ao App\Support\Phone e o servidor falso dos dados de exemplo. Só Kotlin e JVM: testes sem emulador.
plugins {
    alias(libs.plugins.kotlin.jvm)
    alias(libs.plugins.kotlin.serialization)
}

kotlin {
    jvmToolchain(21)
    compilerOptions {
        jvmTarget.set(org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17)
        optIn.add("kotlinx.serialization.ExperimentalSerializationApi")
    }
}

java {
    sourceCompatibility = JavaVersion.VERSION_17
    targetCompatibility = JavaVersion.VERSION_17
}

dependencies {
    api(libs.kotlinx.coroutines.core)
    api(libs.kotlinx.serialization.json)
    testImplementation(libs.junit)
    testImplementation(libs.kotlinx.coroutines.test)
}

// As mesmas respostas reais da API que os testes do núcleo do iPhone decodificam (MobileAppFixturesTest do Laravel).
tasks.test {
    systemProperty("odsign.fixtures", rootProject.file("../ios/ODSignCore/Tests/ODSignCoreTests/Fixtures").absolutePath)
    systemProperty("user.timezone", "America/Sao_Paulo")
    maxHeapSize = "512m"
}

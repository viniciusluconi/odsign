# Release com R8: as bibliotecas trazem as próprias regras; aqui fica só o que é nosso.
# Os modelos da API (kotlinx.serialization) e o app: mantidos inteiros, para o que vem do servidor nunca quebrar.
-keep class br.com.odsign.** { *; }
-keepattributes *Annotation*, InnerClasses, Signature, EnclosingMethod
-dontwarn org.slf4j.**

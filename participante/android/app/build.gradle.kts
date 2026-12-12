import java.util.Properties

plugins {
    id("com.android.application")
    // The Flutter Gradle Plugin must be applied after the Android and Kotlin Gradle plugins.
    id("dev.flutter.flutter-gradle-plugin")
}

// O tenant do build (tool/tenant.dart escreve este arquivo). Sem ele não há app.
// `java.util` não resolve aqui: com o AGP novo `java` é a extensão do Gradle, por isso o import.
val tenant = Properties().apply {
    val arquivo = rootProject.file("tenant.properties")
    if (!arquivo.exists()) {
        throw GradleException("Sem tenant: use ./tool/build.sh <tenant> <apk|appbundle|run>")
    }
    arquivo.reader(Charsets.UTF_8).use { load(it) }
}

android {
    namespace = "app.participante"
    compileSdk = flutter.compileSdkVersion
    ndkVersion = flutter.ndkVersion

    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }

    // AGP 9 desliga resValue por padrão; o nome do app vem do tenant por resValue.
    buildFeatures {
        resValues = true
    }

    defaultConfig {
        applicationId = tenant.getProperty("applicationId")
        resValue("string", "app_name", tenant.getProperty("appName"))
        // You can update the following values to match your application needs.
        // For more information, see: https://flutter.dev/to/review-gradle-config.
        minSdk = flutter.minSdkVersion
        targetSdk = flutter.targetSdkVersion
        // Uses the version code from pubspec.yaml. When using split APKs, 1000 * ABI_VERSION
        // is added automatically by Flutter. (https://developer.android.com/studio/build/configure-apk-splits#configure-APK-versions)
        // You can force using the value of versionCode by specifying the `-P force-version-code-ignoring-abi=true`
        // flag during build.
        versionCode = flutter.versionCode
        versionName = flutter.versionName
    }

    buildTypes {
        release {
            // TODO: Add your own signing config for the release build.
            // Signing with the debug keys for now, so `flutter run --release` works.
            signingConfig = signingConfigs.getByName("debug")
        }
    }
}

kotlin {
    compilerOptions {
        jvmTarget = org.jetbrains.kotlin.gradle.dsl.JvmTarget.JVM_17
    }
}

flutter {
    source = "../.."
}

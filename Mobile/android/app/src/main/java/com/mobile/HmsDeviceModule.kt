package com.mobile

import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.provider.Settings
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import androidx.core.content.FileProvider
import com.facebook.react.bridge.Promise
import com.facebook.react.bridge.ReactApplicationContext
import com.mobile.specs.NativeHmsDeviceSpec
import java.io.File
import java.net.HttpURLConnection
import java.net.URL
import java.security.KeyStore
import java.security.MessageDigest
import java.util.concurrent.Executors
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

class HmsDeviceModule(private val context: ReactApplicationContext) : NativeHmsDeviceSpec(context) {

  private val worker = Executors.newSingleThreadExecutor()

  override fun invalidate() {
    worker.shutdown()
    super.invalidate()
  }

  override fun getVersionName(): String = BuildConfig.VERSION_NAME

  override fun getVersionCode(): Double = BuildConfig.VERSION_CODE.toDouble()

  // Secure storage

  private val preferences
    get() = context.getSharedPreferences("hms_secrets", Context.MODE_PRIVATE)

  private fun secretKey(): SecretKey {
    val store = KeyStore.getInstance("AndroidKeyStore").apply { load(null) }
    (store.getKey(KEY_ALIAS, null) as? SecretKey)?.let { return it }

    val spec =
        KeyGenParameterSpec.Builder(
                KEY_ALIAS,
                KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT,
            )
            .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
            .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
            .build()

    return KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore")
        .apply { init(spec) }
        .generateKey()
  }

  override fun getSecret(key: String, promise: Promise) {
    worker.execute {
      try {
        val saved = preferences.getString(key, null)
        if (saved == null) {
          promise.resolve(null)
          return@execute
        }
        val (iv, data) = saved.split(":").map { Base64.decode(it, Base64.NO_WRAP) }
        val cipher = Cipher.getInstance(TRANSFORMATION)
        cipher.init(Cipher.DECRYPT_MODE, secretKey(), GCMParameterSpec(128, iv))
        promise.resolve(String(cipher.doFinal(data), Charsets.UTF_8))
      } catch (e: Exception) {
        // The key was lost or the value is damaged, so it can never be read again.
        preferences.edit().remove(key).commit()
        promise.resolve(null)
      }
    }
  }

  override fun setSecret(key: String, value: String, promise: Promise) {
    worker.execute {
      try {
        val cipher = Cipher.getInstance(TRANSFORMATION)
        cipher.init(Cipher.ENCRYPT_MODE, secretKey())
        val data = cipher.doFinal(value.toByteArray(Charsets.UTF_8))
        val saved =
            Base64.encodeToString(cipher.iv, Base64.NO_WRAP) +
                ":" +
                Base64.encodeToString(data, Base64.NO_WRAP)
        check(preferences.edit().putString(key, saved).commit())
        promise.resolve(null)
      } catch (e: Exception) {
        promise.reject("storage", "This device could not save your login. Try again.")
      }
    }
  }

  override fun removeSecret(key: String, promise: Promise) {
    worker.execute {
      preferences.edit().remove(key).commit()
      promise.resolve(null)
    }
  }

  // App updates

  override fun installUpdate(url: String, sha256: String, promise: Promise) {
    if (!url.startsWith(RELEASES_URL)) {
      promise.reject("update", "This update link is not allowed.")
      return
    }

    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O &&
        !context.packageManager.canRequestPackageInstalls()) {
      context.startActivity(
          Intent(
                  Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES,
                  Uri.parse("package:${context.packageName}"),
              )
              .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
      )
      promise.reject("permission", "Allow this app to install updates, come back, then tap Update again.")
      return
    }

    worker.execute {
      val file = File(File(context.cacheDir, "updates").apply { mkdirs() }, "update.apk")
      try {
        if (!download(url, file).equals(sha256, ignoreCase = true)) {
          file.delete()
          promise.reject("update", "The download is damaged or has changed, so it was not installed. Try again.")
          return@execute
        }

        val apk = FileProvider.getUriForFile(context, "${context.packageName}.updates", file)
        context.startActivity(
            Intent(Intent.ACTION_VIEW)
                .setDataAndType(apk, "application/vnd.android.package-archive")
                .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_GRANT_READ_URI_PERMISSION)
        )
        promise.resolve(null)
      } catch (e: Exception) {
        file.delete()
        promise.reject("update", "The update could not be downloaded. Check the internet and try again.")
      }
    }
  }

  /** Saves the file and returns its SHA-256. */
  private fun download(url: String, file: File): String {
    val connection = URL(url).openConnection() as HttpURLConnection
    connection.connectTimeout = 15_000
    connection.readTimeout = 30_000

    try {
      check(connection.responseCode == HttpURLConnection.HTTP_OK)
      val digest = MessageDigest.getInstance("SHA-256")

      connection.inputStream.use { input ->
        file.outputStream().use { output ->
          val buffer = ByteArray(64 * 1024)
          while (true) {
            val read = input.read(buffer)
            if (read < 0) break
            digest.update(buffer, 0, read)
            output.write(buffer, 0, read)
          }
        }
      }

      return digest.digest().joinToString("") { "%02x".format(it) }
    } finally {
      connection.disconnect()
    }
  }

  companion object {
    const val NAME = "HmsDevice"
    private const val KEY_ALIAS = "hms_secrets"
    private const val TRANSFORMATION = "AES/GCM/NoPadding"
    private const val RELEASES_URL = "https://github.com/Jamrsx/hms-releases/releases/download/"
  }
}

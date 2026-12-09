package com.mobile

import android.app.Activity
import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Matrix
import android.media.ExifInterface
import android.media.RingtoneManager
import android.net.Uri
import android.os.Build
import android.os.VibrationEffect
import android.os.Vibrator
import android.os.VibratorManager
import android.provider.MediaStore
import android.provider.Settings
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import android.view.WindowManager
import androidx.core.content.FileProvider
import com.facebook.react.bridge.BaseActivityEventListener
import com.facebook.react.bridge.Promise
import com.facebook.react.bridge.ReactApplicationContext
import com.google.mlkit.vision.barcode.common.Barcode
import com.google.mlkit.vision.codescanner.GmsBarcodeScannerOptions
import com.google.mlkit.vision.codescanner.GmsBarcodeScanning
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

  private var photoPromise: Promise? = null

  private val photoListener =
      object : BaseActivityEventListener() {
        override fun onActivityResult(activity: Activity, requestCode: Int, resultCode: Int, data: Intent?) {
          if (requestCode != REQUEST_PHOTO) return
          val promise = photoPromise ?: return
          photoPromise = null

          if (resultCode != Activity.RESULT_OK) {
            rawPhoto().delete()
            promise.resolve(null)
            return
          }

          worker.execute {
            try {
              promise.resolve("file://" + shrink(rawPhoto()).absolutePath)
            } catch (e: Exception) {
              promise.reject("photo", "The photo could not be saved. Take it again.")
            } finally {
              rawPhoto().delete()
            }
          }
        }
      }

  init {
    context.addActivityEventListener(photoListener)
  }

  override fun invalidate() {
    context.removeActivityEventListener(photoListener)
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

  // QR codes and photos

  override fun scanQr(promise: Promise) {
    val activity = context.currentActivity
    if (activity == null) {
      promise.reject("scan", "The scanner could not open. Try again.")
      return
    }

    val options =
        GmsBarcodeScannerOptions.Builder()
            .setBarcodeFormats(Barcode.FORMAT_QR_CODE)
            .enableAutoZoom()
            .build()

    GmsBarcodeScanning.getClient(activity, options)
        .startScan()
        .addOnSuccessListener { promise.resolve(it.rawValue) }
        .addOnCanceledListener { promise.resolve(null) }
        .addOnFailureListener {
          promise.reject("scan", "The scanner could not open. Connect to the internet once, then try again.")
        }
  }

  override fun takePhoto(promise: Promise) {
    val activity = context.currentActivity
    if (activity == null || photoPromise != null) {
      promise.reject("photo", "The camera could not open. Try again.")
      return
    }

    val output = FileProvider.getUriForFile(context, "${context.packageName}.updates", rawPhoto())
    val intent =
        Intent(MediaStore.ACTION_IMAGE_CAPTURE)
            .putExtra(MediaStore.EXTRA_OUTPUT, output)
            .addFlags(Intent.FLAG_GRANT_WRITE_URI_PERMISSION or Intent.FLAG_GRANT_READ_URI_PERMISSION)

    try {
      photoPromise = promise
      activity.startActivityForResult(intent, REQUEST_PHOTO)
    } catch (e: ActivityNotFoundException) {
      photoPromise = null
      promise.reject("photo", "This device has no camera app.")
    }
  }

  override fun clearPhotos(promise: Promise) {
    worker.execute {
      photoFolder().listFiles()?.forEach { it.delete() }
      promise.resolve(null)
    }
  }

  private fun photoFolder(): File = File(context.cacheDir, "photos").apply { mkdirs() }

  private fun rawPhoto(): File = File(photoFolder(), "camera.jpg")

  /** Makes the photo upright and at most 1600 pixels on its longest side, so uploads stay small. */
  private fun shrink(raw: File): File {
    val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
    BitmapFactory.decodeFile(raw.absolutePath, bounds)
    check(bounds.outWidth > 0 && bounds.outHeight > 0)

    var sample = 1
    while (maxOf(bounds.outWidth, bounds.outHeight) / (sample * 2) >= MAX_PHOTO_SIDE) sample *= 2
    val decoded =
        BitmapFactory.decodeFile(raw.absolutePath, BitmapFactory.Options().apply { inSampleSize = sample })

    val matrix = Matrix()
    val scale = MAX_PHOTO_SIDE.toFloat() / maxOf(decoded.width, decoded.height)
    if (scale < 1f) matrix.postScale(scale, scale)
    when (ExifInterface(raw.absolutePath)
        .getAttributeInt(ExifInterface.TAG_ORIENTATION, ExifInterface.ORIENTATION_NORMAL)) {
      ExifInterface.ORIENTATION_ROTATE_90 -> matrix.postRotate(90f)
      ExifInterface.ORIENTATION_ROTATE_180 -> matrix.postRotate(180f)
      ExifInterface.ORIENTATION_ROTATE_270 -> matrix.postRotate(270f)
    }
    val upright = Bitmap.createBitmap(decoded, 0, 0, decoded.width, decoded.height, matrix, true)

    val file = File(photoFolder(), "photo-${System.currentTimeMillis()}.jpg")
    file.outputStream().use { upright.compress(Bitmap.CompressFormat.JPEG, 80, it) }
    if (upright !== decoded) upright.recycle()
    decoded.recycle()
    return file
  }

  // Alerts and screen

  /** The phone's notification sound and a short double buzz, for a new room, request or send-back. */
  override fun alert() {
    try {
      val uri = RingtoneManager.getDefaultUri(RingtoneManager.TYPE_NOTIFICATION)
      RingtoneManager.getRingtone(context, uri)?.play()
    } catch (e: Exception) {
      // A missing sound must never stop the alert.
    }

    val pattern = longArrayOf(0, 300, 150, 300)
    val vibrator =
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
          (context.getSystemService(Context.VIBRATOR_MANAGER_SERVICE) as VibratorManager).defaultVibrator
        } else {
          @Suppress("DEPRECATION") context.getSystemService(Context.VIBRATOR_SERVICE) as Vibrator
        }
    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
      vibrator.vibrate(VibrationEffect.createWaveform(pattern, -1))
    } else {
      @Suppress("DEPRECATION") vibrator.vibrate(pattern, -1)
    }
  }

  /** Keeps the screen on during a shift, and dims it while nobody is touching it. */
  override fun setScreen(keepOn: Boolean, dim: Boolean) {
    val activity = context.currentActivity ?: return
    activity.runOnUiThread {
      val window = activity.window
      if (keepOn) {
        window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
      } else {
        window.clearFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
      }
      window.attributes =
          window.attributes.apply {
            screenBrightness =
                if (keepOn && dim) DIM_BRIGHTNESS else WindowManager.LayoutParams.BRIGHTNESS_OVERRIDE_NONE
          }
    }
  }

  override fun sleepNow() {
    val activity = context.currentActivity ?: return
    activity.runOnUiThread { Kiosk.sleep(activity) }
  }

  // Kiosk

  override fun getKioskState(promise: Promise) {
    val activity = context.currentActivity
    promise.resolve(
        org.json.JSONObject()
            .put("owner", Kiosk.isDeviceOwner(context))
            .put("on", activity != null && Kiosk.isLocked(activity))
            .put("locked", activity != null && Kiosk.isLocked(activity))
            .toString())
  }

  override fun startKiosk(promise: Promise) {
    val activity = context.currentActivity ?: return promise.reject("kiosk", "Open the app first.")
    activity.runOnUiThread {
      try {
        promise.resolve(Kiosk.start(activity))
      } catch (e: Exception) {
        promise.reject("kiosk", "Kiosk mode could not start: ${e.message}")
      }
    }
  }

  /** Each call checks the kiosk password first; the result is "ok", "wrong:<n>" or "locked:<seconds>". */
  override fun exitKiosk(password: String, promise: Promise) = withPassword(password, promise) { Kiosk.exit(it) }

  override fun removeKiosk(password: String, promise: Promise) =
      withPassword(password, promise, admin = true) { Kiosk.remove(it) }

  override fun changeKioskPassword(current: String, next: String, promise: Promise) {
    worker.execute {
      val result = Kiosk.check(context, current)
      if (result == "ok") Kiosk.setPassword(context, next)
      promise.resolve(result)
    }
  }

  private fun withPassword(
      password: String,
      promise: Promise,
      admin: Boolean = false,
      action: (Activity) -> Unit,
  ) {
    val activity = context.currentActivity ?: return promise.reject("kiosk", "Open the app first.")
    worker.execute {
      val result = if (admin) Kiosk.checkAdmin(context, password) else Kiosk.check(context, password)
      if (result != "ok") {
        promise.resolve(result)
        return@execute
      }
      activity.runOnUiThread {
        try {
          action(activity)
          promise.resolve("ok")
        } catch (e: Exception) {
          promise.reject("kiosk", "That didn't work: ${e.message}")
        }
      }
    }
  }

  // App updates

  override fun installUpdate(url: String, sha256: String, promise: Promise) {
    if (!url.startsWith(RELEASES_URL)) {
      promise.reject("update", "This update link is not allowed.")
      return
    }

    val owner = Kiosk.isDeviceOwner(context)

    if (!owner && Build.VERSION.SDK_INT >= Build.VERSION_CODES.O &&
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

        // A kiosk device (device owner) installs by itself and reopens the app afterwards.
        if (owner) {
          Kiosk.installSilently(context, file)
          promise.resolve(null)
          return@execute
        }

        // A pinned app can't open Android's installer, so unpin for the update; it pins again afterwards.
        context.currentActivity?.let { activity -> activity.runOnUiThread { Kiosk.pauseForUpdate(activity) } }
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
    private const val REQUEST_PHOTO = 4801
    private const val MAX_PHOTO_SIDE = 1600
    private const val DIM_BRIGHTNESS = 0.08f
    private const val KEY_ALIAS = "hms_secrets"
    private const val TRANSFORMATION = "AES/GCM/NoPadding"
    private const val RELEASES_URL = "https://github.com/Jamrsx/hms-releases/releases/download/"
  }
}

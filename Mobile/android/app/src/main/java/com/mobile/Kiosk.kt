package com.mobile

import android.app.Activity
import android.app.ActivityManager
import android.app.PendingIntent
import android.app.admin.DeviceAdminReceiver
import android.app.admin.DevicePolicyManager
import android.content.BroadcastReceiver
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.content.pm.PackageInstaller
import android.content.pm.PackageManager
import android.os.Build
import android.os.UserManager
import android.provider.Settings
import android.util.Base64
import androidx.core.view.WindowCompat
import androidx.core.view.WindowInsetsCompat
import androidx.core.view.WindowInsetsControllerCompat
import java.io.File
import java.security.MessageDigest
import java.security.SecureRandom
import javax.crypto.SecretKeyFactory
import javax.crypto.spec.PBEKeySpec

/** Lets the app become the device owner, which full kiosk mode needs. Set once over USB with adb. */
class HmsAdminReceiver : DeviceAdminReceiver()

/** Opens the app again after a silent update, so a kiosk device never sits on the home screen. */
class UpdateReceiver : BroadcastReceiver() {
  override fun onReceive(context: Context, intent: Intent) {
    when (intent.action) {
      Intent.ACTION_MY_PACKAGE_REPLACED ->
          if (Kiosk.isOn(context)) {
            context.startActivity(
                Intent(context, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
          }
      Kiosk.ACTION_INSTALL_STATUS -> {
        // Only a non-owner device ever needs the user to confirm; the owner installs silently.
        if (intent.getIntExtra(PackageInstaller.EXTRA_STATUS, -1) ==
            PackageInstaller.STATUS_PENDING_USER_ACTION) {
          @Suppress("DEPRECATION")
          (intent.getParcelableExtra<Intent>(Intent.EXTRA_INTENT))?.let {
            context.startActivity(it.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
          }
        }
      }
    }
  }
}

/**
 * Pin mode: Android screen pinning keeps this app on the screen. Leaving it in the app needs the kiosk password,
 * which is checked on the device, so it works without internet. The app is no longer a device owner: earlier
 * versions were, and that full kiosk could lock a tablet that lost Wi-Fi, so [dropOwner] undoes it once.
 */
object Kiosk {
  const val ACTION_INSTALL_STATUS = "site.nexiodev.hms.INSTALL_STATUS"

  private const val PREFS = "hms_kiosk"
  private const val KEY_ON = "on"
  private const val KEY_HASH = "password_hash"
  private const val KEY_SALT = "password_salt"
  private const val KEY_FAILS = "fails"
  private const val KEY_LOCKED_UNTIL = "locked_until"
  private const val DEFAULT_PASSWORD = "password"
  private const val ADMIN_SHA256 = "e7d3e769f3f593dadcb8634cc5b09fc90dd3a61c4a06a79cb0923662fe6fae6b"
  private const val MAX_TRIES = 5
  private const val LOCK_MS = 5 * 60 * 1000L

  /** Set by the old full kiosk; cleared when the device owner is dropped. */
  private val RESTRICTIONS =
      listOf(
          UserManager.DISALLOW_SAFE_BOOT,
          UserManager.DISALLOW_FACTORY_RESET,
          UserManager.DISALLOW_ADD_USER,
      )

  /** Pinning is asked for once per app start, so cancelling Android's pin prompt never loops. */
  @Volatile private var askedThisStart = false

  private fun prefs(context: Context) = context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)

  private fun dpm(context: Context) =
      context.getSystemService(Context.DEVICE_POLICY_SERVICE) as DevicePolicyManager

  private fun admin(context: Context) = ComponentName(context, HmsAdminReceiver::class.java)

  fun isDeviceOwner(context: Context): Boolean = dpm(context).isDeviceOwnerApp(context.packageName)

  /** Pin mode was turned on and not turned off with the password. */
  fun isOn(context: Context): Boolean = prefs(context).getBoolean(KEY_ON, false)

  /** The app is pinned to the screen right now. */
  fun isLocked(activity: Activity): Boolean {
    val manager = activity.getSystemService(Context.ACTIVITY_SERVICE) as ActivityManager
    return manager.lockTaskModeState != ActivityManager.LOCK_TASK_MODE_NONE
  }

  /** Pins the app. Android asks the person to confirm with its own prompt. */
  fun start(activity: Activity): String {
    prefs(activity).edit().putBoolean(KEY_ON, true).apply()
    askedThisStart = true
    if (!isLocked(activity)) activity.startLockTask()
    return "pinned"
  }

  /**
   * Called when the app comes to the front. Drops the old device owner, then pins again once per app start
   * (after a restart or an update) while pin mode is on.
   */
  fun resume(activity: Activity) {
    dropOwner(activity)
    if (isOn(activity) && !isLocked(activity) && !askedThisStart) {
      askedThisStart = true
      try {
        activity.startLockTask()
      } catch (e: Exception) {
        // The pin button in the top bar can still pin it.
      }
    }
  }

  /** Unpins for good (after the kiosk password). */
  fun exit(activity: Activity) {
    prefs(activity).edit().putBoolean(KEY_ON, false).commit()
    if (isLocked(activity)) activity.stopLockTask()
  }

  /** Unpins for an update only: pin mode stays on and pins again when the updated app opens. */
  fun pauseForUpdate(activity: Activity) {
    if (isLocked(activity)) activity.stopLockTask()
  }

  /** Kept for the old Remove kiosk button: the same as unpinning now. */
  fun remove(activity: Activity) = exit(activity)

  /** Turns the screen off to save battery: the phone's own screen timeout takes over. */
  fun sleep(activity: Activity) {
    activity.window.clearFlags(android.view.WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
  }

  /**
   * Undoes the old full kiosk: the Home screen switch, the blocked settings and the device owner itself, so the
   * tablet is an ordinary Android device again and the app can be uninstalled like any other.
   */
  fun dropOwner(activity: Activity) {
    val home = ComponentName(activity, "com.mobile.KioskHome")
    val pm = activity.packageManager
    if (pm.getComponentEnabledSetting(home) == PackageManager.COMPONENT_ENABLED_STATE_ENABLED) {
      pm.setComponentEnabledSetting(home, PackageManager.COMPONENT_ENABLED_STATE_DISABLED, PackageManager.DONT_KILL_APP)
    }
    if (!isDeviceOwner(activity)) return

    val dpm = dpm(activity)
    val admin = admin(activity)
    try {
      RESTRICTIONS.forEach { dpm.clearUserRestriction(admin, it) }
      dpm.clearPackagePersistentPreferredActivities(admin, activity.packageName)
      dpm.setKeyguardDisabled(admin, false)
      if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
        dpm.setLockTaskFeatures(admin, DevicePolicyManager.LOCK_TASK_FEATURE_NONE)
      }
      // Ends the old lock task; pinning starts again right after in resume().
      dpm.setLockTaskPackages(admin, arrayOf())
      if (isLocked(activity)) activity.stopLockTask()
    } catch (e: Exception) {
      // Keep going: dropping the device owner matters most.
    }
    try {
      @Suppress("DEPRECATION") dpm.clearDeviceOwnerApp(activity.packageName)
    } catch (e: Exception) {
      // Tried again the next time the app comes to the front.
    }
  }
  // Password: stored as a salted PBKDF2 hash on this device only, so it works without internet.

  private fun hash(password: String, salt: ByteArray): String {
    val spec = PBEKeySpec(password.toCharArray(), salt, 120_000, 256)
    val bytes = SecretKeyFactory.getInstance("PBKDF2WithHmacSHA256").generateSecret(spec).encoded
    return Base64.encodeToString(bytes, Base64.NO_WRAP)
  }

  /** "ok", "wrong:<tries left>" or "locked:<seconds>". The default password is "password". */
  fun check(context: Context, password: String): String =
      attempt(context) {
        val prefs = prefs(context)
        val salt = prefs.getString(KEY_SALT, null)
        val saved = prefs.getString(KEY_HASH, null)
        if (salt == null || saved == null) password == DEFAULT_PASSWORD
        else hash(password, Base64.decode(salt, Base64.NO_WRAP)) == saved
      }

  /**
   * Removing kiosk needs the IT administrator password ("Administrator"), not the kiosk password, so staff who
   * know the kiosk password can't take the device out of kiosk for good. Only its SHA-256 is kept in the app.
   */
  fun checkAdmin(context: Context, password: String): String =
      attempt(context) {
        MessageDigest.getInstance("SHA-256").digest(password.toByteArray(Charsets.UTF_8)).joinToString("") {
          "%02x".format(it)
        } == ADMIN_SHA256
      }

  /** Shared wrong-try limit: 5 wrong passwords lock both for 5 minutes. */
  private fun attempt(context: Context, matches: () -> Boolean): String {
    val prefs = prefs(context)
    val lockedFor = prefs.getLong(KEY_LOCKED_UNTIL, 0) - System.currentTimeMillis()
    if (lockedFor > 0) return "locked:${lockedFor / 1000 + 1}"

    if (matches()) {
      prefs.edit().putInt(KEY_FAILS, 0).apply()
      return "ok"
    }

    val fails = prefs.getInt(KEY_FAILS, 0) + 1
    if (fails >= MAX_TRIES) {
      prefs.edit().putInt(KEY_FAILS, 0).putLong(KEY_LOCKED_UNTIL, System.currentTimeMillis() + LOCK_MS).apply()
      return "locked:${LOCK_MS / 1000}"
    }
    prefs.edit().putInt(KEY_FAILS, fails).apply()
    return "wrong:${MAX_TRIES - fails}"
  }

  fun setPassword(context: Context, password: String) {
    val salt = ByteArray(16).also { SecureRandom().nextBytes(it) }
    prefs(context)
        .edit()
        .putString(KEY_SALT, Base64.encodeToString(salt, Base64.NO_WRAP))
        .putString(KEY_HASH, hash(password, salt))
        .commit()
  }

  // Updates: a device owner installs without asking, so a locked tablet can still update.

  fun installSilently(context: Context, apk: File) {
    val installer = context.packageManager.packageInstaller
    val params = PackageInstaller.SessionParams(PackageInstaller.SessionParams.MODE_FULL_INSTALL)
    params.setAppPackageName(context.packageName)
    val id = installer.createSession(params)
    installer.openSession(id).use { session ->
      apk.inputStream().use { input ->
        session.openWrite("update.apk", 0, apk.length()).use { output ->
          input.copyTo(output)
          session.fsync(output)
        }
      }
      val status =
          PendingIntent.getBroadcast(
              context,
              id,
              Intent(ACTION_INSTALL_STATUS).setPackage(context.packageName),
              PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_MUTABLE,
          )
      session.commit(status.intentSender)
    }
  }
}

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
 * Full kiosk mode. With the app as device owner it uses Android's lock task mode: no home, back-to-launcher,
 * recent apps, status bar, Safe Mode or factory reset from Settings. Without device owner (a personal test
 * phone) it can only ask to be the Home app.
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

  private val RESTRICTIONS =
      listOf(
          UserManager.DISALLOW_SAFE_BOOT,
          UserManager.DISALLOW_FACTORY_RESET,
          UserManager.DISALLOW_ADD_USER,
      )

  private fun prefs(context: Context) = context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)

  private fun dpm(context: Context) =
      context.getSystemService(Context.DEVICE_POLICY_SERVICE) as DevicePolicyManager

  private fun admin(context: Context) = ComponentName(context, HmsAdminReceiver::class.java)

  fun isDeviceOwner(context: Context): Boolean = dpm(context).isDeviceOwnerApp(context.packageName)

  fun isOn(context: Context): Boolean = prefs(context).getBoolean(KEY_ON, false)

  fun isLocked(activity: Activity): Boolean {
    val manager = activity.getSystemService(Context.ACTIVITY_SERVICE) as ActivityManager
    return manager.lockTaskModeState != ActivityManager.LOCK_TASK_MODE_NONE
  }

  fun isHomeApp(context: Context): Boolean {
    val home = Intent(Intent.ACTION_MAIN).addCategory(Intent.CATEGORY_HOME)
    return context.packageManager.resolveActivity(home, 0)?.activityInfo?.packageName ==
        context.packageName
  }

  private fun homeAlias(context: Context) = ComponentName(context, "com.mobile.KioskHome")

  /** Makes the app a Home screen (kiosk on) or an ordinary app again (kiosk off). */
  private fun setHome(context: Context, on: Boolean) {
    context.packageManager.setComponentEnabledSetting(
        homeAlias(context),
        if (on) PackageManager.COMPONENT_ENABLED_STATE_ENABLED else PackageManager.COMPONENT_ENABLED_STATE_DISABLED,
        PackageManager.DONT_KILL_APP,
    )
  }

  /** Device owner: the app is the Home screen even after a restart. */
  private fun pinHome(activity: Activity) {
    setHome(activity, true)
    val dpm = dpm(activity)
    val admin = admin(activity)
    dpm.clearPackagePersistentPreferredActivities(admin, activity.packageName)
    dpm.addPersistentPreferredActivity(
        admin,
        IntentFilter(Intent.ACTION_MAIN).apply {
          addCategory(Intent.CATEGORY_HOME)
          addCategory(Intent.CATEGORY_DEFAULT)
        },
        homeAlias(activity),
    )
  }

  /** Turns kiosk on. Returns "locked" (device owner) or "home" (test mode: the Home app chooser opened). */
  fun start(activity: Activity): String {
    prefs(activity).edit().putBoolean(KEY_ON, true).apply()

    if (!isDeviceOwner(activity)) {
      setHome(activity, true)
      if (!isHomeApp(activity)) {
        activity.startActivity(Intent(Settings.ACTION_HOME_SETTINGS))
      }
      return "home"
    }

    val dpm = dpm(activity)
    val admin = admin(activity)
    dpm.setLockTaskPackages(admin, arrayOf(activity.packageName))
    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
      dpm.setLockTaskFeatures(admin, DevicePolicyManager.LOCK_TASK_FEATURE_NONE)
    }
    RESTRICTIONS.forEach { dpm.addUserRestriction(admin, it) }
    try {
      dpm.setKeyguardDisabled(admin, true)
    } catch (e: Exception) {
      // A screen lock PIN is set; the tablet then asks for it after sleeping.
    }
    // After a restart the device opens straight into the app.
    pinHome(activity)
    activity.startLockTask()
    immersive(activity, true)
    return "locked"
  }

  /** Hides the bottom navigation bar while kiosk is on. A swipe shows it briefly, but its buttons do nothing. */
  fun immersive(activity: Activity, on: Boolean) {
    val controller = WindowCompat.getInsetsController(activity.window, activity.window.decorView)
    if (on) {
      controller.systemBarsBehavior = WindowInsetsControllerCompat.BEHAVIOR_SHOW_TRANSIENT_BARS_BY_SWIPE
      controller.hide(WindowInsetsCompat.Type.navigationBars())
    } else {
      controller.show(WindowInsetsCompat.Type.navigationBars())
    }
  }

  /**
   * Turns the screen off to save battery. A kiosk device has no lock screen, so the power button opens the
   * app again straight away. Elsewhere the phone's own screen timeout takes over.
   */
  fun sleep(activity: Activity) {
    activity.window.clearFlags(android.view.WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
    if (isOn(activity) && isDeviceOwner(activity)) {
      try {
        dpm(activity).lockNow()
      } catch (e: Exception) {
        // Without the lock-screen policy the screen still turns off after the system timeout.
      }
    }
  }

  /** Called when the app comes to the front: a kiosk device locks itself again. */
  fun resume(activity: Activity) {
    if (!isOn(activity) || !isDeviceOwner(activity)) return
    // Also repairs a device updated from a version where the app was always a Home screen.
    pinHome(activity)
    if (!isLocked(activity)) {
      try {
        activity.startLockTask()
      } catch (e: Exception) {
        // Lock task is not allowed yet; the next start fixes it.
      }
    }
    immersive(activity, true)
  }

  /** Leaves kiosk for now (for Front Office or IT). It comes back with Start kiosk. */
  fun exit(activity: Activity) {
    prefs(activity).edit().putBoolean(KEY_ON, false).commit()
    if (isDeviceOwner(activity)) {
      val dpm = dpm(activity)
      val admin = admin(activity)
      // Taking the app off the lock task list unlocks every window of it at once (the Home button can open
      // a second one), and the Home button goes back to the normal launcher.
      dpm.setLockTaskPackages(admin, arrayOf())
      dpm.clearPackagePersistentPreferredActivities(admin, activity.packageName)
      try {
        dpm.setKeyguardDisabled(admin, false)
      } catch (e: Exception) {
        // Nothing to undo.
      }
    }
    if (isLocked(activity)) {
      activity.stopLockTask()
    }
    immersive(activity, false)
    // The app stops being a Home screen, so the Home button and app switcher work normally again.
    setHome(activity, false)
  }

  /** Removes kiosk completely, so the device can be used normally and the app uninstalled. */
  fun remove(activity: Activity) {
    exit(activity)
    if (!isDeviceOwner(activity)) return

    val dpm = dpm(activity)
    val admin = admin(activity)
    RESTRICTIONS.forEach { dpm.clearUserRestriction(admin, it) }
    dpm.clearPackagePersistentPreferredActivities(admin, activity.packageName)
    dpm.setLockTaskPackages(admin, arrayOf())
    @Suppress("DEPRECATION") dpm.clearDeviceOwnerApp(activity.packageName)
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

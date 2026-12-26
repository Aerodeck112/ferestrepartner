package ro.ferestrepartner.tableta;

import android.app.admin.DevicePolicyManager;
import android.app.admin.SystemUpdatePolicy;
import android.content.ComponentName;
import android.content.Context;
import android.content.Intent;
import android.content.IntentFilter;
import android.content.pm.ApplicationInfo;
import android.content.pm.PackageManager;
import android.content.pm.ResolveInfo;
import android.os.Build;
import android.os.UserManager;
import android.provider.Settings;

import java.util.ArrayList;
import java.util.List;

/**
 * What makes the tablet a showroom tablet. It works only when the app is the device owner, which is set once,
 * on a reset tablet: by the QR code from the panel (at the first "Welcome" screen) or by one adb command.
 */
final class Policy {
    private Policy() {}

    private static final String[] RESTRICTIONS = {
        UserManager.DISALLOW_SAFE_BOOT,              // no way around the app by starting in safe mode
        UserManager.DISALLOW_ADD_USER,               // no guest or second user
        UserManager.DISALLOW_MOUNT_PHYSICAL_MEDIA,   // no USB stick or card
        UserManager.DISALLOW_USB_FILE_TRANSFER,      // a cable gives power only
        UserManager.DISALLOW_FACTORY_RESET,          // nobody erases it from Settings (released by the PIN)
        UserManager.DISALLOW_CREATE_WINDOWS,         // no other app draws over the catalogue
    };

    static DevicePolicyManager dpm(Context c) {
        return (DevicePolicyManager) c.getSystemService(Context.DEVICE_POLICY_SERVICE);
    }

    static ComponentName admin(Context c) { return new ComponentName(c, KioskAdmin.class); }

    static boolean isOwner(Context c) {
        try { return dpm(c).isDeviceOwnerApp(c.getPackageName()); } catch (Exception e) { return false; }
    }

    /** Lock the tablet to this app. Safe to repeat (every start applies it again). */
    static boolean apply(Context c) {
        if (!isOwner(c)) return false;
        DevicePolicyManager dpm = dpm(c);
        ComponentName admin = admin(c);
        String me = c.getPackageName();
        try {
            dpm.setLockTaskPackages(admin, new String[] {me});
            if (Build.VERSION.SDK_INT >= 28) {
                // no Home, no Recents, no notifications, no power menu: the screen still turns off with the button
                dpm.setLockTaskFeatures(admin, DevicePolicyManager.LOCK_TASK_FEATURE_NONE);
            }
            IntentFilter home = new IntentFilter(Intent.ACTION_MAIN);
            home.addCategory(Intent.CATEGORY_HOME);
            home.addCategory(Intent.CATEGORY_DEFAULT);
            dpm.addPersistentPreferredActivity(admin, home, new ComponentName(c, MainActivity.class));
            dpm.setKeyguardDisabled(admin, true);
            dpm.setStatusBarDisabled(admin, true);
            // the screen stays on while the tablet is on its charger (AC, USB, wireless)
            dpm.setGlobalSetting(admin, Settings.Global.STAY_ON_WHILE_PLUGGED_IN, "7");
            for (String r : RESTRICTIONS) dpm.addUserRestriction(admin, r);
            if (Build.VERSION.SDK_INT >= 28) dpm.addUserRestriction(admin, UserManager.DISALLOW_SYSTEM_ERROR_DIALOGS);
            // Android updates install at night, not in front of a customer
            dpm.setSystemUpdatePolicy(admin, SystemUpdatePolicy.createWindowedInstallPolicy(120, 300));
            suspendOthers(c, true);
        } catch (Exception e) {
            App.lastError = "policy: " + e.getMessage();
        }
        return true;
    }

    /**
     * The apps someone installed (games, social apps, shops) stop: no screen, no notification, no background work.
     * Android's own parts stay, because the catalogue needs them (the web engine, the keyboard for the Wi-Fi password).
     */
    static void suspendOthers(Context c, boolean on) {
        if (!isOwner(c)) return;
        List<String> list = new ArrayList<>();
        PackageManager pm = c.getPackageManager();
        for (ApplicationInfo a : pm.getInstalledApplications(0)) {
            if ((a.flags & (ApplicationInfo.FLAG_SYSTEM | ApplicationInfo.FLAG_UPDATED_SYSTEM_APP)) != 0) continue;
            if (a.packageName.equals(c.getPackageName())) continue;
            list.add(a.packageName);
        }
        if (list.isEmpty()) return;
        try {
            dpm(c).setPackagesSuspended(admin(c), list.toArray(new String[0]), on);
        } catch (Exception e) {
            App.lastError = "suspend: " + e.getMessage();
        }
    }

    /** For Wi-Fi or Android settings, behind the PIN: other apps may open for a few minutes. */
    static void allowSettings(Context c, boolean on) {
        if (!isOwner(c)) return;
        List<String> pk = new ArrayList<>();
        pk.add(c.getPackageName());
        if (on) {
            Intent wifi = new Intent(Settings.ACTION_WIFI_SETTINGS);
            for (ResolveInfo r : c.getPackageManager().queryIntentActivities(wifi, 0)) pk.add(r.activityInfo.packageName);
            pk.add("com.android.settings");
        }
        try {
            dpm(c).setLockTaskPackages(admin(c), pk.toArray(new String[0]));
            dpm(c).setStatusBarDisabled(admin(c), !on);
        } catch (Exception e) {
            App.lastError = "settings: " + e.getMessage();
        }
    }

    /** Give the tablet back: an ordinary Android tablet again (the app stays installed and can be removed). */
    static void release(Context c) {
        if (!isOwner(c)) return;
        DevicePolicyManager dpm = dpm(c);
        ComponentName admin = admin(c);
        try {
            suspendOthers(c, false);
            for (String r : RESTRICTIONS) dpm.clearUserRestriction(admin, r);
            if (Build.VERSION.SDK_INT >= 28) dpm.clearUserRestriction(admin, UserManager.DISALLOW_SYSTEM_ERROR_DIALOGS);
            dpm.clearPackagePersistentPreferredActivities(admin, c.getPackageName());
            dpm.setStatusBarDisabled(admin, false);
            dpm.setKeyguardDisabled(admin, false);
            dpm.setSystemUpdatePolicy(admin, null);
            dpm.setGlobalSetting(admin, Settings.Global.STAY_ON_WHILE_PLUGGED_IN, "0");
            dpm.setLockTaskPackages(admin, new String[0]);
            dpm.clearDeviceOwnerApp(c.getPackageName());
        } catch (Exception e) {
            App.lastError = "release: " + e.getMessage();
        }
    }
}

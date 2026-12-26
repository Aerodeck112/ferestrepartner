package ro.ferestrepartner.tableta;

import android.content.Context;
import android.content.pm.PackageInfo;
import android.os.Build;

final class BuildInfo {
    private BuildInfo() {}

    private static PackageInfo info(Context c) {
        try { return c.getPackageManager().getPackageInfo(c.getPackageName(), 0); } catch (Exception e) { return null; }
    }

    static String name(Context c) { PackageInfo p = info(c); return p == null ? "?" : p.versionName; }

    @SuppressWarnings("deprecation")
    static long code(Context c) {
        PackageInfo p = info(c);
        if (p == null) return 0;
        return Build.VERSION.SDK_INT >= 28 ? p.getLongVersionCode() : p.versionCode;
    }
}

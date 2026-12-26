package ro.ferestrepartner.tableta;

import android.app.PendingIntent;
import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.pm.PackageInstaller;

import org.json.JSONObject;

import java.io.File;
import java.io.FileInputStream;
import java.io.FileOutputStream;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.security.MessageDigest;

/**
 * A newer app version published on the site installs by itself, without anyone touching the tablet
 * (Android allows it only to the app that manages the tablet). The file is checked against its SHA-256 first.
 */
final class Updater {
    private Updater() {}

    private static volatile boolean busy = false;

    static void start(Context c, JSONObject up) {
        if (busy || !Policy.isOwner(c)) return;
        busy = true;
        try {
            String url = up.getString("url");
            if (url.startsWith("/")) url = Config.site(c) + url;
            if (!android.net.Uri.parse(url).getHost().equals(Config.host(c))) throw new Exception("other host");
            File f = new File(c.getCacheDir(), "update.apk");
            HttpURLConnection h = (HttpURLConnection) new URL(url).openConnection();
            h.setConnectTimeout(20000);
            h.setReadTimeout(60000);
            MessageDigest md = MessageDigest.getInstance("SHA-256");
            try (InputStream in = h.getInputStream(); OutputStream o = new FileOutputStream(f)) {
                byte[] b = new byte[65536];
                int n;
                while ((n = in.read(b)) > 0) { o.write(b, 0, n); md.update(b, 0, n); }
            } finally { h.disconnect(); }
            StringBuilder sb = new StringBuilder();
            for (byte x : md.digest()) sb.append(String.format("%02x", x));
            if (!sb.toString().equalsIgnoreCase(up.optString("sha256"))) throw new Exception("checksum");

            PackageInstaller pi = c.getPackageManager().getPackageInstaller();
            PackageInstaller.SessionParams p = new PackageInstaller.SessionParams(PackageInstaller.SessionParams.MODE_FULL_INSTALL);
            p.setAppPackageName(c.getPackageName());
            int id = pi.createSession(p);
            try (PackageInstaller.Session s = pi.openSession(id)) {
                try (InputStream in = new FileInputStream(f); OutputStream o = s.openWrite("app", 0, f.length())) {
                    byte[] b = new byte[65536];
                    int n;
                    while ((n = in.read(b)) > 0) o.write(b, 0, n);
                    s.fsync(o);
                }
                Intent i = new Intent(c, Status.class);
                PendingIntent pend = PendingIntent.getBroadcast(c, id, i, PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_MUTABLE);
                s.commit(pend.getIntentSender());
            }
        } catch (Exception e) {
            App.lastError = "update: " + e.getMessage();
            busy = false;
        }
    }

    /** Android's answer about the install (the app restarts by itself after a successful one). */
    public static class Status extends BroadcastReceiver {
        @Override
        public void onReceive(Context c, Intent i) {
            int s = i.getIntExtra(PackageInstaller.EXTRA_STATUS, PackageInstaller.STATUS_FAILURE);
            if (s != PackageInstaller.STATUS_SUCCESS) {
                App.lastError = "update: " + i.getStringExtra(PackageInstaller.EXTRA_STATUS_MESSAGE);
                busy = false;
            }
        }
    }
}

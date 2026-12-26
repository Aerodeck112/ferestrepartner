package ro.ferestrepartner.tableta;

import android.content.Context;
import android.content.SharedPreferences;
import android.os.PersistableBundle;

import java.security.MessageDigest;
import java.util.UUID;

/** What the tablet keeps: the site address, its key for the site, the maintenance PIN (only its hash) and its own id. */
final class Config {
    static final String DEFAULT_SITE = "https://ferestrepartner.ro";

    private Config() {}

    static SharedPreferences prefs(Context c) {
        return c.getApplicationContext().getSharedPreferences("fp", Context.MODE_PRIVATE);
    }

    static String site(Context c) {
        String s = prefs(c).getString("site", DEFAULT_SITE);
        return s.endsWith("/") ? s.substring(0, s.length() - 1) : s;
    }

    static String host(Context c) {
        return android.net.Uri.parse(site(c)).getHost();
    }

    static String token(Context c) { return prefs(c).getString("token", ""); }

    static boolean hasPin(Context c) { return !prefs(c).getString("pin_hash", "").isEmpty(); }

    static String deviceId(Context c) {
        SharedPreferences p = prefs(c);
        String id = p.getString("device_id", "");
        if (id.isEmpty()) {
            id = UUID.randomUUID().toString();
            p.edit().putString("device_id", id).apply();
        }
        return id;
    }

    /** The values the panel puts in the setup QR code (or that the site sends back later). */
    static void save(Context c, PersistableBundle b) {
        if (b == null) return;
        SharedPreferences.Editor e = prefs(c).edit();
        for (String k : new String[] {"site", "pair", "name"}) {
            String v = b.getString(k);
            if (v != null && !v.isEmpty()) e.putString(k, v);
        }
        e.apply();
    }

    static void setPin(Context c, String hash, String salt) {
        if (hash == null || hash.isEmpty() || salt == null) return;
        prefs(c).edit().putString("pin_hash", hash).putString("pin_salt", salt).apply();
    }

    static boolean checkPin(Context c, String pin) {
        String hash = prefs(c).getString("pin_hash", "");
        if (hash.isEmpty() || pin == null || pin.isEmpty()) return false;
        return MessageDigest.isEqual(hash.toLowerCase().getBytes(), sha256(prefs(c).getString("pin_salt", "") + pin).getBytes());
    }

    static String sha256(String s) {
        try {
            byte[] d = MessageDigest.getInstance("SHA-256").digest(s.getBytes("UTF-8"));
            StringBuilder sb = new StringBuilder();
            for (byte x : d) sb.append(String.format("%02x", x));
            return sb.toString();
        } catch (Exception e) {
            return "";
        }
    }
}

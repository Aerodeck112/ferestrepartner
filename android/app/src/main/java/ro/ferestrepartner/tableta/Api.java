package ro.ferestrepartner.tableta;

import android.content.Context;
import android.content.Intent;
import android.content.IntentFilter;
import android.os.BatteryManager;
import android.os.Build;
import android.os.SystemClock;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.util.ArrayList;
import java.util.List;

/** The two calls to the site: pairing the tablet once, then reporting every minute and taking the panel's commands. */
final class Api {
    private Api() {}

    static final class Result {
        int code;
        JSONObject body = new JSONObject();
    }

    static final List<Long> done = new ArrayList<>();

    static Result post(Context c, String path, JSONObject body, boolean auth) {
        Result r = new Result();
        HttpURLConnection h = null;
        try {
            h = (HttpURLConnection) new URL(Config.site(c) + path).openConnection();
            h.setConnectTimeout(15000);
            h.setReadTimeout(20000);
            h.setRequestMethod("POST");
            h.setDoOutput(true);
            h.setRequestProperty("Content-Type", "application/json");
            h.setRequestProperty("Accept", "application/json");
            if (auth) h.setRequestProperty("Authorization", "Bearer " + Config.token(c));
            try (OutputStream o = h.getOutputStream()) { o.write(body.toString().getBytes("UTF-8")); }
            r.code = h.getResponseCode();
            InputStream in = r.code < 400 ? h.getInputStream() : h.getErrorStream();
            if (in != null) {
                ByteArrayOutputStream buf = new ByteArrayOutputStream();
                byte[] b = new byte[8192];
                int n;
                while ((n = in.read(b)) > 0) buf.write(b, 0, n);
                String s = buf.toString("UTF-8").trim();
                if (s.startsWith("{")) r.body = new JSONObject(s);
            }
        } catch (Exception e) {
            r.code = 0;
            App.lastError = "net: " + e.getClass().getSimpleName();
        } finally {
            if (h != null) h.disconnect();
        }
        return r;
    }

    static JSONObject about(Context c) throws Exception {
        JSONObject o = new JSONObject();
        o.put("device", Config.deviceId(c));
        o.put("model", Build.MANUFACTURER + " " + Build.MODEL);
        o.put("android", Build.VERSION.RELEASE);
        o.put("version", BuildInfo.name(c));
        o.put("version_code", BuildInfo.code(c));
        return o;
    }

    /** One-time pairing with the code shown in the panel. Returns null when it worked, otherwise what went wrong. */
    static String pair(Context c, String code) {
        try {
            JSONObject o = about(c);
            o.put("code", code.trim());
            Result r = post(c, "/tableta/api/asociere", o, false);
            if (r.code == 200 && r.body.optString("token").length() > 20) {
                Config.prefs(c).edit().putString("token", r.body.getString("token")).putString("name", r.body.optString("name")).apply();
                Config.setPin(c, r.body.optString("pin_hash"), r.body.optString("pin_salt"));
                return null;
            }
            if (r.code == 0) return "Site-ul nu răspunde. Verificați Wi-Fi-ul și adresa site-ului.";
            return r.body.optString("message", "Codul nu a fost acceptat (" + r.code + ").");
        } catch (Exception e) {
            return e.getMessage();
        }
    }

    /** The report sent every minute. Returns the commands to run (or null when the site did not answer). */
    static JSONArray report(Context c) {
        if (Config.token(c).isEmpty()) return null;
        try {
            JSONObject o = about(c);
            Intent bat = c.registerReceiver(null, new IntentFilter(Intent.ACTION_BATTERY_CHANGED));
            if (bat != null) {
                int level = bat.getIntExtra(BatteryManager.EXTRA_LEVEL, -1), scale = bat.getIntExtra(BatteryManager.EXTRA_SCALE, 100);
                if (level >= 0 && scale > 0) o.put("battery", Math.round(level * 100f / scale));
                o.put("charging", bat.getIntExtra(BatteryManager.EXTRA_PLUGGED, 0) != 0);
            }
            o.put("state", App.state);
            o.put("owner", Policy.isOwner(c));
            o.put("uptime", SystemClock.elapsedRealtime() / 1000);
            o.put("error", App.lastError);
            JSONArray d = new JSONArray();
            synchronized (done) { for (Long id : done) d.put(id); }
            o.put("done", d);
            Result r = post(c, "/tableta/api/stare", o, true);
            if (r.code == 401) {                       // removed from the panel: pair again
                Config.prefs(c).edit().remove("token").apply();
                return null;
            }
            if (r.code != 200) return null;
            synchronized (done) { done.clear(); }
            App.lastSync = System.currentTimeMillis();
            App.lastError = "";
            Config.setPin(c, r.body.optString("pin_hash"), r.body.optString("pin_salt"));
            if (r.body.has("name")) Config.prefs(c).edit().putString("name", r.body.optString("name")).apply();
            JSONObject up = r.body.optJSONObject("update");
            if (up != null && up.optInt("version_code") > BuildInfo.code(c)) Updater.start(c, up);
            return r.body.optJSONArray("commands");
        } catch (Exception e) {
            App.lastError = "report: " + e.getMessage();
            return null;
        }
    }
}

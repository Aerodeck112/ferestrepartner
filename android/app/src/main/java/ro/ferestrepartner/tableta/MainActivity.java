package ro.ferestrepartner.tableta;

import android.annotation.SuppressLint;
import android.app.Activity;
import android.app.ActivityManager;
import android.app.AlertDialog;
import android.content.Context;
import android.content.Intent;
import android.graphics.Color;
import android.net.ConnectivityManager;
import android.net.Network;
import android.net.Uri;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.text.InputType;
import android.view.Gravity;
import android.view.KeyEvent;
import android.view.MotionEvent;
import android.view.View;
import android.view.WindowInsets;
import android.view.WindowInsetsController;
import android.view.WindowManager;
import android.webkit.JavascriptInterface;
import android.webkit.PermissionRequest;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.EditText;
import android.widget.FrameLayout;
import android.widget.LinearLayout;
import android.widget.TextView;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

/**
 * The catalogue from the site (ferestrepartner.ro/tableta/) on the whole screen, locked: the customer sees only
 * this. The way out is hidden: seven quick touches in the top-left corner, then the PIN set in the panel.
 */
public class MainActivity extends Activity {
    static final String EXTRA_RELOAD = "reload";
    private static final long REPORT_EVERY = 60_000L;

    private WebView web;
    private View offline;
    private TextView offlineText;
    private final Handler main = new Handler(Looper.getMainLooper());
    private final ExecutorService io = Executors.newSingleThreadExecutor();
    private boolean loadedOnce = false;

    // the hidden corner: 7 touches within 5 seconds
    private int taps = 0;
    private long firstTap = 0;
    private int wrongPins = 0;
    private long pinBlockedUntil = 0;

    @SuppressLint({"SetJavaScriptEnabled", "AddJavascriptInterface"})
    @Override
    protected void onCreate(Bundle saved) {
        super.onCreate(saved);
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON
            | WindowManager.LayoutParams.FLAG_SHOW_WHEN_LOCKED | WindowManager.LayoutParams.FLAG_TURN_SCREEN_ON);
        if (Build.VERSION.SDK_INT >= 27) { setShowWhenLocked(true); setTurnScreenOn(true); }
        Policy.apply(this);

        FrameLayout root = new FrameLayout(this);
        root.setBackgroundColor(Color.parseColor("#2c3135"));
        web = new WebView(this);
        web.setBackgroundColor(Color.parseColor("#2c3135"));
        WebSettings s = web.getSettings();
        s.setJavaScriptEnabled(true);
        s.setDomStorageEnabled(true);
        s.setDatabaseEnabled(true);
        s.setMediaPlaybackRequiresUserGesture(false);     // the presentation videos start by themselves (muted)
        s.setAllowFileAccess(false);
        s.setAllowContentAccess(false);
        s.setSupportMultipleWindows(false);
        s.setJavaScriptCanOpenWindowsAutomatically(false);
        s.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        s.setCacheMode(WebSettings.LOAD_DEFAULT);
        s.setSupportZoom(false);
        s.setBuiltInZoomControls(false);
        s.setUserAgentString(s.getUserAgentString() + " FerestrePartnerTableta/" + BuildInfo.name(this));
        web.setOverScrollMode(View.OVER_SCROLL_NEVER);
        web.setLongClickable(false);
        web.setOnLongClickListener(v -> true);             // no "copy / share / search" menu
        web.setHapticFeedbackEnabled(false);
        web.addJavascriptInterface(new Bridge(), "FPTablet");
        web.setWebViewClient(new Client());
        web.setWebChromeClient(new WebChromeClient() {
            @Override public void onPermissionRequest(PermissionRequest r) { r.deny(); }   // no camera, no microphone
        });
        root.addView(web, new FrameLayout.LayoutParams(-1, -1));

        offline = buildOffline();
        offline.setVisibility(View.GONE);
        root.addView(offline, new FrameLayout.LayoutParams(-1, -1));
        setContentView(root);

        load();
        main.postDelayed(reporter, 5_000);
        watchNetwork();
    }

    private String startUrl() { return Config.site(this) + "/tableta/?aplicatie=1"; }

    private void load() {
        offline.setVisibility(View.GONE);
        web.loadUrl(startUrl());
    }

    @Override
    protected void onResume() {
        super.onResume();
        App.get().cancelRelock();
        Policy.allowSettings(this, false);
        Policy.apply(this);
        hideBars();
        lock();
        if (App.reloadWanted) { App.reloadWanted = false; load(); }
        web.onResume();
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        if (intent.getBooleanExtra(EXTRA_RELOAD, false)) load();
    }

    @Override
    protected void onPause() {
        web.onPause();
        super.onPause();
    }

    @Override
    public void onWindowFocusChanged(boolean hasFocus) {
        super.onWindowFocusChanged(hasFocus);
        if (hasFocus) hideBars();
    }

    /** Lock task mode: with the app as device owner Android asks nothing; otherwise it is screen pinning, with a prompt. */
    private void lock() {
        ActivityManager am = (ActivityManager) getSystemService(Context.ACTIVITY_SERVICE);
        if (am.getLockTaskModeState() != ActivityManager.LOCK_TASK_MODE_NONE) return;
        if (!Policy.isOwner(this)) return;            // not set up yet: the setup guide explains it
        try { startLockTask(); } catch (Exception e) { App.lastError = "lock: " + e.getMessage(); }
    }

    @SuppressWarnings("deprecation")
    private void hideBars() {
        if (Build.VERSION.SDK_INT >= 30) {
            WindowInsetsController c = getWindow().getInsetsController();
            if (c != null) {
                c.hide(WindowInsets.Type.systemBars());
                c.setSystemBarsBehavior(WindowInsetsController.BEHAVIOR_SHOW_TRANSIENT_BARS_BY_SWIPE);
            }
        } else {
            getWindow().getDecorView().setSystemUiVisibility(View.SYSTEM_UI_FLAG_IMMERSIVE_STICKY | View.SYSTEM_UI_FLAG_FULLSCREEN
                | View.SYSTEM_UI_FLAG_HIDE_NAVIGATION | View.SYSTEM_UI_FLAG_LAYOUT_STABLE
                | View.SYSTEM_UI_FLAG_LAYOUT_FULLSCREEN | View.SYSTEM_UI_FLAG_LAYOUT_HIDE_NAVIGATION);
        }
    }

    @SuppressWarnings("MissingSuperCall")
    @Override
    public void onBackPressed() {
        // the catalogue has its own "Înapoi" button; the system Back does nothing
    }

    @Override
    public boolean dispatchKeyEvent(KeyEvent e) {
        int k = e.getKeyCode();
        if (k == KeyEvent.KEYCODE_BACK || k == KeyEvent.KEYCODE_MENU || k == KeyEvent.KEYCODE_SEARCH
            || k == KeyEvent.KEYCODE_APP_SWITCH || k == KeyEvent.KEYCODE_ASSIST) return true;
        return super.dispatchKeyEvent(e);
    }

    @Override
    public boolean dispatchTouchEvent(MotionEvent ev) {
        if (ev.getActionMasked() == MotionEvent.ACTION_DOWN) {
            float w = getWindow().getDecorView().getWidth(), h = getWindow().getDecorView().getHeight();
            boolean corner = ev.getX() < Math.max(w * 0.12f, 90) && ev.getY() < Math.max(h * 0.12f, 90);
            long now = ev.getEventTime();   // when the finger touched, even if the screen is busy drawing
            if (!corner || now - firstTap > 5000) { taps = 0; firstTap = now; }
            if (corner && ++taps >= 7) { taps = 0; askPin(); }
        }
        return super.dispatchTouchEvent(ev);
    }

    private void askPin() {
        if (!Config.hasPin(this)) { openMaintenance(); return; }   // a new tablet, before pairing: setup is open
        long now = System.currentTimeMillis();
        if (now < pinBlockedUntil) return;
        EditText in = new EditText(this);
        in.setInputType(InputType.TYPE_CLASS_NUMBER | InputType.TYPE_NUMBER_VARIATION_PASSWORD);
        in.setGravity(Gravity.CENTER);
        in.setTextSize(28);
        AlertDialog d = new AlertDialog.Builder(this)
            .setTitle("PIN administrator")
            .setView(in)
            .setPositiveButton("Intră", (x, y) -> {
                if (Config.checkPin(this, in.getText().toString())) {
                    wrongPins = 0;
                    openMaintenance();
                } else if (++wrongPins >= 5) {
                    wrongPins = 0;
                    pinBlockedUntil = System.currentTimeMillis() + 60_000;
                }
            })
            .setNegativeButton("Renunță", null)
            .create();
        d.setOnShowListener(x -> main.postDelayed(d::dismiss, 30_000));
        d.show();
        in.requestFocus();
        if (d.getWindow() != null) d.getWindow().setSoftInputMode(WindowManager.LayoutParams.SOFT_INPUT_STATE_ALWAYS_VISIBLE);
    }

    private void openMaintenance() { startActivity(new Intent(this, MaintenanceActivity.class)); }

    // ------------------------------------------------------------------ when the site cannot be reached
    private View buildOffline() {
        LinearLayout box = new LinearLayout(this);
        box.setOrientation(LinearLayout.VERTICAL);
        box.setGravity(Gravity.CENTER);
        box.setBackgroundColor(Color.parseColor("#2c3135"));
        TextView title = new TextView(this);
        title.setText("Ferestre Partner");
        title.setTextColor(Color.WHITE);
        title.setTextSize(34);
        title.setGravity(Gravity.CENTER);
        offlineText = new TextView(this);
        offlineText.setTextColor(Color.parseColor("#c9cdd0"));
        offlineText.setTextSize(18);
        offlineText.setGravity(Gravity.CENTER);
        offlineText.setPadding(40, 30, 40, 0);
        box.addView(title);
        box.addView(offlineText);
        box.setOnClickListener(v -> load());
        return box;
    }

    private void showOffline() {
        offlineText.setText("Catalogul se încarcă imediat ce tableta are internet.\nAtingeți ecranul pentru a încerca din nou.");
        offline.setVisibility(View.VISIBLE);
        main.removeCallbacks(retry);
        main.postDelayed(retry, 30_000);
    }

    private final Runnable retry = () -> { if (offline.getVisibility() == View.VISIBLE) load(); };

    private void watchNetwork() {
        ConnectivityManager cm = (ConnectivityManager) getSystemService(Context.CONNECTIVITY_SERVICE);
        try {
            cm.registerDefaultNetworkCallback(new ConnectivityManager.NetworkCallback() {
                @Override public void onAvailable(Network n) {
                    main.post(() -> { if (offline.getVisibility() == View.VISIBLE || !loadedOnce) load(); });
                }
            });
        } catch (Exception ignored) {}
    }

    private class Client extends WebViewClient {
        /** Only the tablet pages of the site open here; any other link stays closed. */
        @Override
        public boolean shouldOverrideUrlLoading(WebView v, WebResourceRequest r) {
            Uri u = r.getUrl();
            return !(Config.host(MainActivity.this).equals(u.getHost()) && u.getPath() != null && u.getPath().startsWith("/tableta"));
        }

        @Override
        public void onPageFinished(WebView v, String url) {
            if (url.startsWith(Config.site(MainActivity.this) + "/tableta")) loadedOnce = true;
        }

        @Override
        public void onReceivedError(WebView v, WebResourceRequest r, WebResourceError e) {
            if (r.isForMainFrame()) showOffline();
        }
    }

    // ------------------------------------------------------------------ the page tells the app what it shows
    private class Bridge {
        @JavascriptInterface public void state(String s) { App.state = s == null ? "" : s.substring(0, Math.min(s.length(), 20)); }
        @JavascriptInterface public String version() { return BuildInfo.name(MainActivity.this); }
    }

    // ------------------------------------------------------------------ the report to the panel, every minute
    private final Runnable reporter = new Runnable() {
        @Override public void run() {
            io.execute(() -> {
                Context c = MainActivity.this;
                String pair = Config.prefs(c).getString("pair", "");
                if (Config.token(c).isEmpty() && !pair.isEmpty() && Api.pair(c, pair) == null) {
                    Config.prefs(c).edit().remove("pair").apply();   // set up from the QR code: paired by itself
                }
                JSONArray cmds = Api.report(c);
                if (cmds != null && cmds.length() > 0) main.post(() -> execute(cmds));
            });
            main.postDelayed(this, REPORT_EVERY);
        }
    };

    private void execute(JSONArray cmds) {
        for (int i = 0; i < cmds.length(); i++) {
            JSONObject c = cmds.optJSONObject(i);
            if (c == null) continue;
            String type = c.optString("type");
            switch (type) {
                case "reload": load(); break;
                case "clear": web.clearCache(true); load(); break;
                case "restart": main.postDelayed(this::recreate, 500); break;
                default: break;
            }
            synchronized (Api.done) { Api.done.add(c.optLong("id")); }
        }
    }

    @Override
    protected void onDestroy() {
        main.removeCallbacksAndMessages(null);
        io.shutdownNow();
        web.destroy();
        super.onDestroy();
    }
}

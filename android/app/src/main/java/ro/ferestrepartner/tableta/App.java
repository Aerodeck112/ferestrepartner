package ro.ferestrepartner.tableta;

import android.app.Application;
import android.content.Intent;
import android.os.Handler;
import android.os.Looper;

/** Shared state, and the watchdog that brings the catalogue back after maintenance. */
public class App extends Application {
    static volatile String state = "";       // what the catalogue reports: "standby" or "app"
    static volatile String lastError = "";
    static volatile long lastSync = 0;
    static volatile boolean reloadWanted = false;

    private static App self;
    private final Handler main = new Handler(Looper.getMainLooper());
    private final Runnable back = this::bringBack;

    @Override
    public void onCreate() {
        super.onCreate();
        self = this;
    }

    static App get() { return self; }

    /** After the PIN screen let the tablet go back to the catalogue by itself, even if someone walks away. */
    void relockIn(long minutes) {
        main.removeCallbacks(back);
        main.postDelayed(back, minutes * 60_000L);
    }

    void cancelRelock() { main.removeCallbacks(back); }

    void bringBack() {
        Intent i = new Intent(this, MainActivity.class);
        i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_REORDER_TO_FRONT);
        try { startActivity(i); } catch (Exception ignored) {}
    }
}

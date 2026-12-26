package ro.ferestrepartner.tableta;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.Intent;
import android.graphics.Color;
import android.graphics.Typeface;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.provider.Settings;
import android.text.InputType;
import android.view.Gravity;
import android.view.View;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;

import java.text.DateFormat;
import java.util.Date;
import java.util.concurrent.Executors;

/** Behind the PIN: pairing with the site, Wi-Fi, reload, and giving the tablet back. Closes by itself after 3 minutes. */
public class MaintenanceActivity extends Activity {
    private final Handler main = new Handler(Looper.getMainLooper());
    private final Runnable close = this::finish;
    private TextView status;

    @Override
    protected void onCreate(Bundle b) {
        super.onCreate(b);
        ScrollView scroll = new ScrollView(this);
        LinearLayout box = new LinearLayout(this);
        box.setOrientation(LinearLayout.VERTICAL);
        box.setPadding(56, 48, 56, 48);
        scroll.addView(box);

        box.addView(text("Tableta Ferestre Partner — administrare", 26, true));
        status = text("", 16, false);
        box.addView(status);
        refreshStatus();

        box.addView(text("Adresa site-ului", 15, true));
        EditText site = new EditText(this);
        site.setInputType(InputType.TYPE_TEXT_VARIATION_URI);
        site.setText(Config.site(this));
        box.addView(site);

        box.addView(text("Cod de asociere (din panou → Tabletă de prezentare)", 15, true));
        EditText code = new EditText(this);
        code.setInputType(InputType.TYPE_CLASS_NUMBER);
        code.setHint("6 cifre");
        box.addView(code);
        box.addView(button("Asociază tableta cu site-ul", v -> {
            String url = site.getText().toString().trim();
            if (!url.startsWith("https://") && !url.startsWith("http://10.0.2.2")) url = "https://" + url.replaceFirst("^https?://", "");
            Config.prefs(this).edit().putString("site", url).apply();
            String c = code.getText().toString();
            status.setText("Se asociază…");
            Executors.newSingleThreadExecutor().execute(() -> {
                String err = Api.pair(this, c);
                main.post(() -> {
                    refreshStatus();
                    if (err != null) status.append("\n\n" + err);
                    else { App.reloadWanted = true; status.append("\n\nAsociată. PIN-ul și comenzile vin acum din panou."); }
                });
            });
        }));

        box.addView(text("Tableta", 15, true));
        box.addView(button("Wi-Fi (setările se deschid 5 minute)", v -> {
            Policy.allowSettings(this, true);
            App.get().relockIn(5);
            try { stopLockTask(); } catch (Exception ignored) {}
            startActivity(new Intent(Settings.ACTION_WIFI_SETTINGS));
        }));
        box.addView(button("Reîncarcă catalogul", v -> { App.reloadWanted = true; finish(); }));
        box.addView(button("Înapoi la catalog", v -> finish()));

        box.addView(text("Scoaterea din modul showroom", 15, true));
        box.addView(text("Tableta redevine o tabletă Android obișnuită: bara de sus, butoanele și celelalte aplicații revin. "
            + "Pentru a o bloca din nou e nevoie de resetare la setările din fabrică și de codul QR din panou.", 14, false));
        Button release = button("Eliberează tableta", v -> new AlertDialog.Builder(this)
            .setTitle("Eliberați tableta?")
            .setMessage("Clienții vor putea ieși din aplicație și deschide orice.")
            .setPositiveButton("Da, eliberează", (x, y) -> {
                try { stopLockTask(); } catch (Exception ignored) {}
                Policy.release(this);
                finishAffinity();
                Intent home = new Intent(Intent.ACTION_MAIN).addCategory(Intent.CATEGORY_HOME).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
                startActivity(Intent.createChooser(home, "Ecran de pornire"));
            })
            .setNegativeButton("Renunță", null).show());
        release.setTextColor(Color.parseColor("#b3261e"));
        box.addView(release);

        setContentView(scroll);
    }

    private void refreshStatus() {
        String name = Config.prefs(this).getString("name", "");
        StringBuilder s = new StringBuilder();
        s.append("Aplicația ").append(BuildInfo.name(this)).append(" · ").append(Build.MANUFACTURER).append(' ').append(Build.MODEL)
            .append(" · Android ").append(Build.VERSION.RELEASE);
        s.append("\nMod showroom (aplicația administrează tableta): ").append(Policy.isOwner(this) ? "DA" : "NU — vezi ghidul din panou");
        s.append("\nAsociată cu site-ul: ").append(Config.token(this).isEmpty() ? "NU" : "DA" + (name.isEmpty() ? "" : " (" + name + ")"));
        if (App.lastSync > 0) s.append("\nUltimul contact cu site-ul: ").append(DateFormat.getTimeInstance().format(new Date(App.lastSync)));
        if (!App.lastError.isEmpty()) s.append("\nUltima eroare: ").append(App.lastError);
        status.setText(s.toString());
    }

    private TextView text(String t, int size, boolean bold) {
        TextView v = new TextView(this);
        v.setText(t);
        v.setTextSize(size);
        v.setTextColor(Color.parseColor("#2c3135"));
        if (bold) v.setTypeface(Typeface.DEFAULT_BOLD);
        v.setPadding(0, bold ? 36 : 8, 0, 8);
        return v;
    }

    private Button button(String t, View.OnClickListener l) {
        Button b = new Button(this);
        b.setText(t);
        b.setAllCaps(false);
        b.setGravity(Gravity.CENTER);
        b.setOnClickListener(l);
        return b;
    }

    @Override
    protected void onResume() {
        super.onResume();
        main.removeCallbacks(close);
        main.postDelayed(close, 180_000);
    }

    @Override
    public void onUserInteraction() {
        main.removeCallbacks(close);
        main.postDelayed(close, 180_000);
    }

    @Override
    protected void onPause() {
        main.removeCallbacks(close);
        super.onPause();
    }
}

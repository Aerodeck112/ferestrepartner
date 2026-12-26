package ro.ferestrepartner.tableta;

import android.app.Activity;
import android.app.admin.DevicePolicyManager;
import android.os.Bundle;
import android.os.PersistableBundle;

/** Android 12+: the last step of the QR setup. The rules are applied here and on every start. */
public class PolicyComplianceActivity extends Activity {
    @Override
    protected void onCreate(Bundle b) {
        super.onCreate(b);
        PersistableBundle extras = getIntent().getParcelableExtra(DevicePolicyManager.EXTRA_PROVISIONING_ADMIN_EXTRAS_BUNDLE);
        Config.save(this, extras);
        Policy.apply(this);
        setResult(RESULT_OK);
        finish();
    }
}

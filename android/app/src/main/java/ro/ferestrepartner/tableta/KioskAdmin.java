package ro.ferestrepartner.tableta;

import android.app.admin.DeviceAdminReceiver;
import android.app.admin.DevicePolicyManager;
import android.content.Context;
import android.content.Intent;
import android.os.PersistableBundle;

/** Android tells the app here that it now manages the tablet. */
public class KioskAdmin extends DeviceAdminReceiver {
    @Override
    public void onProfileProvisioningComplete(Context c, Intent intent) {
        PersistableBundle extras = intent.getParcelableExtra(DevicePolicyManager.EXTRA_PROVISIONING_ADMIN_EXTRAS_BUNDLE);
        Config.save(c, extras);
        Policy.apply(c);
        Intent i = new Intent(c, MainActivity.class).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK);
        c.startActivity(i);
    }

    @Override
    public void onEnabled(Context c, Intent intent) {
        Policy.apply(c);
    }
}

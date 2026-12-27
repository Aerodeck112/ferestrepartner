<?php

namespace App\Filament\Pages;

use App\Http\Controllers\SiteUpdateUploadController;
use App\Support\SiteUpdate;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * Setări › Actualizări: the super-admin uploads the update archive and installs it from the panel (see SiteUpdate).
 * Steps: upload (in pieces) → check (what changes) → install files (old ones copied aside) → database → done; undo.
 */
class SiteUpdates extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCloudArrowUp;

    protected static string|\UnitEnum|null $navigationGroup = 'Setări';

    protected static ?string $navigationLabel = 'Actualizări';

    protected static ?int $navigationSort = 90;

    protected static ?string $title = 'Actualizări';

    protected static ?string $slug = 'actualizari';

    protected string $view = 'filament.pages.site-updates';

    /** The archive being looked at: "u:<id>" (uploaded here) or "m:<file>" (put in storage/app/actualizari by hand). */
    public ?string $archive = null;

    #[Locked]
    public ?array $check = null;

    /** checked → installed (files written, database next) → done */
    #[Locked]
    public ?string $step = null;

    public ?string $message = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('updates.manage') ?? false;
    }

    protected function updater(): SiteUpdate
    {
        return app(SiteUpdate::class);
    }

    protected function path(?string $key): ?string
    {
        if ($key === null) {
            return null;
        }
        $store = $this->updater()->store();
        $path = match (true) {
            preg_match('/^u:([a-z0-9]{20,40})$/', $key, $m) === 1 => $store.'/incarcate/'.$m[1].'.zip',
            preg_match('/^m:([A-Za-z0-9._-]{1,120}\.zip)$/', $key, $m) === 1 => $store.'/'.$m[1],
            default => null,
        };

        return $path && is_file($path) ? $path : null;
    }

    /** Called by the page's script when the last piece has arrived, or by "Verifică" for an archive put on the server by hand. */
    public function inspect(string $key): void
    {
        abort_unless(static::canAccess(), 403);
        $path = $this->path($key);
        if (! $path) {
            Notification::make()->title('Arhiva nu mai este pe server. Încărcați-o din nou.')->danger()->send();

            return;
        }
        $this->archive = $key;
        $this->check = $this->updater()->inspect($path);
        unset($this->check['files']);   // the list of fingerprints is not needed in the page
        $this->step = 'checked';
        $this->message = null;
    }

    public function discard(): void
    {
        abort_unless(static::canAccess(), 403);
        if (($path = $this->path($this->archive)) && str_contains($path, '/incarcate/')) {
            @unlink($path);
        }
        $this->reset('archive', 'check', 'step', 'message');
    }

    public function install(): void
    {
        abort_unless(static::canAccess(), 403);
        $path = $this->path($this->archive);
        if (! $path || ! ($this->check['ok'] ?? false)) {
            return;
        }
        $r = $this->updater()->install($path, auth()->user()->email);
        $this->message = $r['message'];
        if (! $r['ok']) {
            $this->step = 'failed';
            Notification::make()->title('Actualizarea nu s-a instalat')->body($r['message'])->danger()->persistent()->send();

            return;
        }
        if (str_contains($path, '/incarcate/')) {
            @unlink($path);
        }
        $this->step = 'installed';   // the page calls finish() right away, in a new request with the new code
    }

    public function finish(): void
    {
        abort_unless(static::canAccess(), 403);
        if ($this->step !== 'installed') {
            return;
        }
        $r = $this->updater()->finish();
        $this->step = 'done';
        $this->message = $r['ok'] ? 'Actualizarea este instalată, iar baza de date este la zi.'
            : 'Fișierele sunt instalate, dar baza de date nu s-a putut actualiza: '.Str::limit($r['output'], 400)
              .' Încercați din nou din Setări › Actualizare bază de date sau anulați actualizarea de mai jos.';
        Notification::make()->title($r['ok'] ? 'Actualizare instalată' : 'Baza de date nu s-a actualizat')
            ->{$r['ok'] ? 'success' : 'danger'}()->persistent()->send();
    }

    public function undo(string $stamp): void
    {
        abort_unless(static::canAccess(), 403);
        $last = $this->updater()->undoable();
        if (! $last || $last['backup'] !== $stamp) {
            return;
        }
        $r = $this->updater()->restore($stamp);
        $this->reset('archive', 'check', 'step');
        $this->message = $r['message'];
        Notification::make()->title($r['ok'] ? 'Actualizarea a fost anulată' : 'Anularea nu a reușit')->body($r['message'])
            ->{$r['ok'] ? 'success' : 'danger'}()->persistent()->send();
    }

    /** Brings the public site back if an update stopped while it was on hold, and finishes the database step. */
    public function siteUp(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->updater()->maintenance(false);
        Notification::make()->title('Site-ul public funcționează din nou')->success()->send();
    }

    public function resumeFinish(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->step = 'installed';
        $this->finish();
    }

    protected function getViewData(): array
    {
        $u = $this->updater();
        $manual = array_map('basename', glob($u->store().'/*.zip') ?: []);

        return [
            'version' => $u->version(),
            'down' => app()->isDownForMaintenance(),
            'unfinished' => ($h = $u->history()[0] ?? null) && $h['state'] === 'installed' && $this->step === null,
            'problems' => $u->problems(),
            'history' => $u->history(),
            'undoable' => $u->undoable(),
            'manual' => $manual,
            'uploadUrl' => route('updates.upload'),
            'chunk' => SiteUpdateUploadController::CHUNK,
        ];
    }
}

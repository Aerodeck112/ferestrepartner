<?php

namespace App\Filament\Pages;

use App\Jobs\RebuildAiIndex;
use App\Models\AiChunk;
use App\Models\AiConversation;
use App\Models\AiUsage;
use App\Models\Setting;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiRequest;
use App\Support\AiSettings;
use App\Support\Locales;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Partner AI settings (brief §14): provider, model, encrypted keys, limits, budget, sources, retention. */
class AiSettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|\UnitEnum|null $navigationGroup = 'Partner AI';

    protected static ?int $navigationSort = 9;

    protected static ?string $navigationLabel = 'Setări și consum';

    protected static ?string $title = 'Partner AI — setări și consum';

    protected static ?string $slug = 'partner-ai/setari';

    public ?array $data = [];

    public const NUMBERS = ['monthly_budget', 'per_ip_hour', 'per_conversation', 'per_day', 'max_chars', 'retention_days'];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('ai.manage') ?? false;
    }

    public function mount(): void
    {
        $data = ['enabled' => (bool) AiSettings::get('enabled'), 'provider' => AiSettings::provider(), 'effort' => AiSettings::get('effort'),
            'sources' => AiSettings::sources()];
        foreach (self::NUMBERS as $k) {
            $data[$k] = AiSettings::get($k);
        }
        foreach (AiSettings::PROVIDERS as $p) {
            $data['model_'.$p] = AiSettings::model($p);
        }
        $data['names'] = (array) Setting::get('ai', 'names', []) + ['ro' => 'Partner AI'];
        $data['taglines'] = (array) Setting::get('ai', 'taglines', []);
        $prices = AiSettings::prices($data['provider'], $data['model_'.$data['provider']]);
        $data['price_in'] = $prices['in'];
        $data['price_out'] = $prices['out'];
        $this->form->fill($data);
    }

    protected function keyField(string $provider, string $label): TextInput
    {
        $source = $provider === 'places' ? (Setting::get('ai', 'key_places') ? 'admin' : (config('ai.google_places.env_key') ? 'env' : null)) : AiSettings::keySource($provider);

        return TextInput::make('key_'.$provider)->label($label)->password()->autocomplete('new-password')->maxLength(400)
            ->placeholder(match ($source) {
                'admin' => 'Cheie salvată — lasă gol ca să o păstrezi', 'env' => 'Folosește cheia din fișierul .env al serverului', default => 'Nicio cheie configurată'
            })
            ->helperText('Se păstrează criptată și nu se mai afișează după salvare. Scrie „sterge” ca să elimini cheia salvată.')
            ->dehydrateStateUsing(fn ($state) => is_string($state) ? trim($state) : null);
    }

    public function form(Schema $schema): Schema
    {
        $codes = Locales::activeCodes();
        $providers = collect(AiSettings::PROVIDERS)->mapWithKeys(fn ($p) => [$p => config("ai.providers.$p.label")])->all();

        return $schema->statePath('data')->components([
            Section::make('Asistent pe site')->columns(2)->schema([
                Toggle::make('enabled')->label('Afișează asistentul pe site')->columnSpanFull()
                    ->helperText('Butonul apare pe site doar dacă există și o cheie pentru furnizorul ales, iar bugetul lunii nu a fost atins.'),
                ...collect($codes)->map(fn ($l) => TextInput::make("names.$l")->label('Nume ('.strtoupper($l).')')->maxLength(60)
                    ->placeholder('Partner AI')->required($l === 'ro'))->all(),
                ...collect($codes)->map(fn ($l) => TextInput::make("taglines.$l")->label('Descriere scurtă ('.strtoupper($l).')')->maxLength(90)
                    ->placeholder(trans('assistant.tagline', [], $l)))->all(),
            ]),
            Section::make('Furnizor AI')->columns(2)
                ->description('Cheile API nu se scriu niciodată în codul sursă: se salvează aici (criptat) sau în fișierul .env al serverului (ANTHROPIC_API_KEY, OPENAI_API_KEY, GEMINI_API_KEY).')
                ->schema([
                    Select::make('provider')->label('Furnizor')->options($providers)->required()->live(),
                    Select::make('model_anthropic')->label('Model')->options(collect(config('ai.providers.anthropic.models'))->map(fn ($m) => $m['label']))
                        ->visible(fn (Get $get) => $get('provider') === 'anthropic')->required(fn (Get $get) => $get('provider') === 'anthropic'),
                    TextInput::make('model_openai')->label('Model (ID din contul OpenAI)')->maxLength(80)
                        ->visible(fn (Get $get) => $get('provider') === 'openai')->required(fn (Get $get) => $get('provider') === 'openai'),
                    TextInput::make('model_gemini')->label('Model (ID din Google AI Studio)')->maxLength(80)
                        ->visible(fn (Get $get) => $get('provider') === 'gemini')->required(fn (Get $get) => $get('provider') === 'gemini'),
                    Select::make('effort')->label('Nivel de analiză (Claude)')->options(['low' => 'Scăzut — răspunsuri rapide, cost mic (recomandat pentru chat)', 'medium' => 'Mediu', 'high' => 'Ridicat — mai lent, cost mai mare'])
                        ->visible(fn (Get $get) => $get('provider') === 'anthropic'),
                    $this->keyField('anthropic', 'Cheie API Anthropic')->visible(fn (Get $get) => $get('provider') === 'anthropic'),
                    $this->keyField('openai', 'Cheie API OpenAI')->visible(fn (Get $get) => $get('provider') === 'openai'),
                    $this->keyField('gemini', 'Cheie API Google Gemini')->visible(fn (Get $get) => $get('provider') === 'gemini'),
                    TextInput::make('price_in')->label('Preț intrare (USD / 1 milion tokeni)')->numeric()->minValue(0)->maxValue(1000)
                        ->helperText('Pentru estimarea costurilor. Pre-completat doar pentru modelele Claude; pentru alți furnizori, din lista lor de prețuri.'),
                    TextInput::make('price_out')->label('Preț ieșire (USD / 1 milion tokeni)')->numeric()->minValue(0)->maxValue(1000),
                ]),
            Section::make('Limite și buget')->columns(3)
                ->description('Protejează costurile și site-ul. Când bugetul lunii este atins, asistentul dispare de pe site până luna viitoare sau până mărești bugetul.')
                ->schema([
                    TextInput::make('monthly_budget')->label('Buget lunar (USD, estimat)')->numeric()->minValue(0)->maxValue(100000)->required()->helperText('0 = fără limită'),
                    TextInput::make('per_day')->label('Mesaje pe zi (tot site-ul)')->numeric()->integer()->minValue(1)->maxValue(100000)->required(),
                    TextInput::make('per_ip_hour')->label('Mesaje pe oră de la aceeași conexiune')->numeric()->integer()->minValue(1)->maxValue(500)->required(),
                    TextInput::make('per_conversation')->label('Mesaje într-o conversație')->numeric()->integer()->minValue(2)->maxValue(200)->required(),
                    TextInput::make('max_chars')->label('Lungimea unui mesaj (caractere)')->numeric()->integer()->minValue(100)->maxValue(4000)->required(),
                    TextInput::make('retention_days')->label('Păstrarea conversațiilor (zile)')->numeric()->integer()->minValue(1)->maxValue(730)->required()
                        ->helperText('Apoi se șterg automat. O conversație transformată în solicitare rămâne în istoricul solicitării din CRM.'),
                ]),
            Section::make('Surse de informații')
                ->description('Asistentul răspunde doar din aceste surse. Paginile se citesc exact cum le vede vizitatorul (doar cele publicate). Indexul se reface în fiecare noapte sau din butonul „Actualizează baza de cunoștințe”.')
                ->schema([
                    CheckboxList::make('sources')->label('Surse folosite')->options(AiSettings::SOURCES)->required()->columns(1),
                ]),
            Section::make('Google Places (prospectare B2B)')->collapsed()
                ->description('Folosită de modulul Partner Business Intelligence pentru căutarea companiilor. Fără cheie, căutarea automată este oprită; prospecții se pot adăuga manual sau prin import.')
                ->schema([$this->keyField('places', 'Cheie API Google Places')]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.pages.ai-status')->viewData(['s' => $this->stats()]),
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Salvează')->submit('save')])]),
        ]);
    }

    public function save(): void
    {
        $d = $this->form->getState();
        Setting::put('ai', 'enabled', (bool) $d['enabled']);
        Setting::put('ai', 'provider', $d['provider']);
        foreach (AiSettings::PROVIDERS as $p) {
            if (array_key_exists('model_'.$p, $d)) {
                Setting::put('ai', 'model_'.$p, filled($d['model_'.$p]) ? trim($d['model_'.$p]) : null);
            }
        }
        foreach ([...AiSettings::PROVIDERS, 'places'] as $p) {
            $key = $d['key_'.$p] ?? null;
            if (is_string($key) && mb_strtolower($key) === 'sterge') {
                Setting::put('ai', 'key_'.$p, null);
            } elseif (filled($key)) {
                Setting::put('ai', 'key_'.$p, $key, encrypt: true);
            }
        }
        if (isset($d['effort'])) {
            Setting::put('ai', 'effort', $d['effort']);
        }
        foreach (self::NUMBERS as $k) {
            Setting::put('ai', $k, $k === 'monthly_budget' ? (float) $d[$k] : (int) $d[$k]);
        }
        $oldSources = AiSettings::sources();
        Setting::put('ai', 'sources', array_values($d['sources']));
        Setting::put('ai', 'names', array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : null, $d['names'] ?? [])));
        Setting::put('ai', 'taglines', array_filter(array_map(fn ($v) => is_string($v) ? trim($v) : null, $d['taglines'] ?? [])));
        $model = $d['model_'.$d['provider']] ?? null;
        $prices = (array) Setting::get('ai', 'prices', []);
        if ($d['price_in'] !== null && $d['price_in'] !== '' && $d['price_out'] !== null && $d['price_out'] !== '') {
            $prices[$d['provider'].':'.$model] = ['in' => (float) $d['price_in'], 'out' => (float) $d['price_out']];
        } else {
            unset($prices[$d['provider'].':'.$model]);
        }
        Setting::put('ai', 'prices', $prices);
        Cache::forget('fp.ai.month_cost');
        if ($oldSources !== AiSettings::sources()) {
            RebuildAiIndex::dispatch();
        }
        Notification::make()->title('Setări salvate')->success()
            ->body(AiSettings::configured() ? null : 'Asistentul nu poate funcționa încă: lipsește cheia API sau modelul pentru furnizorul ales.')->send();
        $this->mount();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('test')->label('Testează conexiunea')->icon('heroicon-o-signal')->color('gray')
                ->disabled(fn () => ! AiSettings::configured())
                ->tooltip(fn () => AiSettings::configured() ? 'Trimite un mesaj scurt furnizorului și afișează răspunsul (cost foarte mic).' : 'Configurează întâi modelul și cheia API.')
                ->action(function () {
                    try {
                        $r = AiClient::send('test', new AiRequest('You are checking that the connection works.', [['role' => 'user', 'text' => 'Reply with the single word OK.']], [], 512));
                        Notification::make()->success()->title('Conexiune reușită')
                            ->body('Model: '.$r->model.' · răspuns: „'.Str::limit($r->text ?: '(gol)', 40).'” · tokeni: '.$r->usage['input'].' + '.$r->usage['output'])->send();
                    } catch (\Throwable $e) {
                        Notification::make()->danger()->title('Conexiunea nu funcționează')->body(Str::limit($e->getMessage(), 300))->persistent()->send();
                    }
                }),
            Action::make('reindex')->label('Actualizează baza de cunoștințe')->icon('heroicon-o-arrow-path')->color('gray')
                ->action(function () {
                    RebuildAiIndex::dispatch();
                    Notification::make()->success()->title('Actualizarea a pornit')->body('Paginile publicate sunt recitite în cel mult câteva minute.')->send();
                }),
        ];
    }

    public function stats(): array
    {
        $month = now('Europe/Bucharest')->startOfMonth()->utc();
        $usage = AiUsage::where('created_at', '>=', $month);
        $unknownPrice = (clone $usage)->whereNull('cost')->where('ok', true)->count();
        $conv = AiConversation::where('created_at', '>=', $month);

        return [
            'enabled' => (bool) AiSettings::get('enabled'),
            'configured' => AiSettings::configured(),
            'live' => AiSettings::assistantLive(),
            'over_budget' => AiSettings::overBudget(),
            'provider' => config('ai.providers.'.AiSettings::provider().'.label'),
            'model' => AiSettings::model(),
            'key_source' => AiSettings::keySource(AiSettings::provider()),
            'cost' => AiSettings::monthCost(),
            'budget' => (float) AiSettings::get('monthly_budget'),
            'unknown_price' => $unknownPrice,
            'requests' => (clone $usage)->count(),
            'errors' => (clone $usage)->where('ok', false)->count(),
            'last_error' => AiUsage::where('ok', false)->latest('id')->value('error'),
            'conversations' => (clone $conv)->count(),
            'leads' => (clone $conv)->whereNotNull('lead_id')->count(),
            'flagged' => (clone $conv)->where('flagged', true)->count(),
            'chunks' => AiChunk::count(),
            'indexed_at' => AiChunk::max('created_at'),
            'by_feature' => (clone $usage)->selectRaw('feature, count(*) as n, sum(cost) as cost')->groupBy('feature')->get(),
        ];
    }
}

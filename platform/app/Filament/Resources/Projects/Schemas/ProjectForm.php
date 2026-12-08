<?php

namespace App\Filament\Resources\Projects\Schemas;

use App\Models\Language;
use App\Models\ProjectCategory;
use App\Support\Locales;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ProjectForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Group::make([
                Section::make('Fotografii')
                    ->description('Trage fotografiile aici sau apasă pentru a le alege. Ordinea se schimbă prin tragere; prima fotografie este coperta ferestrei din portofoliu.')
                    ->schema([
                        FileUpload::make('photos')->hiddenLabel()
                            ->multiple()->reorderable()->appendFiles()->panelLayout('grid')
                            ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/avif'])
                            ->disk('media')->directory('proiecte/'.date('Y'))->visibility('public')
                            ->maxSize(20 * 1024)->maxFiles(80)->minFiles(1)->required()
                            ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => Str::limit(Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'foto', 60, '')
                                .'-'.Str::lower(Str::random(6)).'.'.strtolower($file->getClientOriginalExtension()))
                            ->helperText('JPG, PNG, WebP sau AVIF, maximum 20 MB pe fotografie. Site-ul generează automat variantele optimizate.'),
                    ]),
                Section::make('Denumire și descriere')
                    ->description('Româna este obligatorie. Lasă o limbă goală ca să se afișeze textul în română.')
                    ->schema([
                        Tabs::make('Limbi')->contained(false)->tabs(self::languageTabs()),
                    ]),
            ])->columnSpan(2),

            Group::make([
                Section::make('Publicare')->schema([
                    Select::make('status')->label('Stare')->required()->default('draft')->native(false)
                        ->options(['draft' => 'Ciornă (nu apare pe site)', 'published' => 'Publicată']),
                    Toggle::make('is_featured')->label('Afișează pe pagina principală'),
                    Toggle::make('needs_review')->label('Titlu provizoriu — de verificat')
                        ->helperText('Lucrările importate fără nume au titlu provizoriu. Debifează după ce verifici denumirea; până atunci pagina lucrării nu este indexată în Google.'),
                    TextInput::make('sort')->label('Ordine')->numeric()->default(0)->helperText('Numerele mici apar primele.'),
                ]),
                Section::make('Categorie și loc')->schema([
                    Select::make('project_category_id')->label('Categoria lucrării')->required()->native(false)
                        ->options(fn () => ProjectCategory::with('translations')->orderBy('sort')->get()->mapWithKeys(fn ($c) => [$c->id => $c->name('ro')]))
                        ->helperText('Apare pe canatul din dreapta al ferestrei.'),
                    TextInput::make('locality')->label('Localitate')->maxLength(120),
                    TextInput::make('county')->label('Județ')->maxLength(120),
                    TextInput::make('year')->label('Anul execuției')->numeric()->minValue(2003)->maxValue((int) date('Y') + 1),
                ]),
            ])->columnSpan(1),
        ]);
    }

    protected static function languageTabs(): array
    {
        $default = Locales::default();

        return Language::orderByDesc('is_default')->orderBy('sort')->get()->map(function (Language $lang) use ($default) {
            $req = $lang->code === $default;

            return Tab::make($lang->native_name ?? strtoupper($lang->code))
                ->badge($lang->is_active ? null : 'inactivă')
                ->schema([
                    Group::make([
                        Grid::make(2)->schema([
                            TextInput::make('title')->label('Denumirea lucrării')->required($req)->maxLength(160)
                                ->helperText('Apare pe canatul din stânga al ferestrei.')
                                ->live(onBlur: true)
                                ->afterStateUpdated(function (Set $set, Get $get, ?string $state) {
                                    if (blank($get('slug')) && filled($state)) {
                                        $set('slug', Str::slug($state));
                                    }
                                }),
                            TextInput::make('slug')->label('Adresă (URL)')->maxLength(160)
                                ->prefix(Str::after(Locales::url(__('routes.portfolio', [], $lang->code), $lang->code), '://'))
                                ->rule('nullable')->rule('regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                                ->helperText('Se completează automat din denumire.'),
                        ]),
                        Textarea::make('summary')->label('Rezumat scurt')->rows(2)->maxLength(300),
                        Textarea::make('description')->label('Descrierea lucrării')->rows(6),
                        Grid::make(2)->schema([
                            TextInput::make('building_type')->label('Tip clădire')->placeholder('ex.: casă, hotel, hală')->maxLength(120),
                            TextInput::make('systems_used')->label('Sisteme folosite')->placeholder('ex.: Salamander bluEvolution 82')->maxLength(255),
                        ]),
                        Section::make('SEO (opțional)')->collapsed()->compact()->schema([
                            TextInput::make('meta_title')->label('Titlu SEO')->maxLength(70),
                            Textarea::make('meta_description')->label('Descriere SEO')->rows(2)->maxLength(160),
                        ]),
                    ])->statePath('tr.'.$lang->code),
                ]);
        })->all();
    }
}

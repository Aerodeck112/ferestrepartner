<?php

namespace Database\Seeders;

use App\Models\TranslationTerm;
use Illuminate\Database\Seeder;

/**
 * Starter technical dictionary. Brands and system names found on the current site are kept as they are (approved).
 * The trade terms are PROPOSALS ("propus") until a native speaker from the joinery trade confirms them in
 * Admin › Traduceri › Dicționar tehnic; only approved terms are checked automatically. Create-only: entries edited
 * in the admin are never overwritten.
 */
class TranslationTermSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Salamander', 'Aluprof', 'Reynaers', 'Cortizo', 'MACO', 'bluEvolution', 'evolutionDrive', 'MasterPatio', 'MB77HS', 'Greta', 'Uw'] as $brand) {
            TranslationTerm::firstOrCreate(['term' => $brand], ['do_not_translate' => true, 'status' => 'approved',
                'notes' => $brand === 'Uw' ? 'Coeficientul de transfer termic al ferestrei; se scrie la fel în toate limbile.' : 'Marcă / denumire de sistem.']);
        }

        // ro => [en, fr, hu, es, it, bg, de, notes]
        $terms = [
            'tâmplărie PVC' => ['PVC windows and doors', 'menuiserie PVC', 'műanyag nyílászárók|műanyag nyílászáró', 'carpintería de PVC', 'serramenti in PVC', 'PVC дограма', 'Kunststofffenster|Kunststofffenster und -türen', null],
            'tâmplărie din aluminiu' => ['aluminium windows and doors|aluminum windows and doors', 'menuiserie aluminium', 'alumínium nyílászárók|alumínium nyílászáró', 'carpintería de aluminio', 'serramenti in alluminio', 'алуминиева дограма', 'Aluminiumfenster|Aluminiumfenster und -türen', null],
            'uși culisante' => ['sliding doors|sliding door', 'portes coulissantes|baie coulissante', 'tolóajtók|tolóajtó', 'puertas correderas', 'porte scorrevoli', 'плъзгащи врати', 'Schiebetüren|Schiebetür', null],
            'uși armonice' => ['bi-fold doors|bifold doors', 'portes accordéon|baie accordéon|portes pliantes', 'harmonikaajtók|harmonikaajtó', 'puertas plegables', 'porte a soffietto', 'хармоникови врати', 'Faltschiebetüren|Faltschiebetür', null],
            'uși pivotante' => ['pivot doors|pivot door', 'portes pivotantes|porte pivotante', 'pivotajtók|pivotajtó', 'puertas pivotantes', 'porte pivotanti', 'пивотни врати', 'Pivottüren|Pivottür', null],
            'ferestre oscilobatante' => ['tilt and turn windows|tilt-and-turn windows', 'fenêtres oscillo-battantes', 'bukó-nyíló ablakok|bukó-nyíló ablak', 'ventanas oscilobatientes', 'finestre anta-ribalta', null, 'Dreh-Kipp-Fenster', null],
            'feronerie' => ['hardware', 'quincaillerie|ferrures', 'vasalat|vasalatok', 'herrajes', 'ferramenta', 'обков', 'Beschläge|Beschlag', 'Mecanismele ferestrei (închidere, balamale), nu „ironmongery” generic.'],
            'garnituri' => ['gaskets|seals', 'joints', 'tömítések|tömítés', 'juntas', 'guarnizioni', 'уплътнения', 'Dichtungen', null],
            'glaf' => ['interior window sill|window sill|window board', 'tablette intérieure|tablette de fenêtre', 'belső párkány|belső ablakpárkány', 'alféizar interior', 'davanzale interno', null, 'Innenfensterbank|Fensterbank', 'Glaf = pervazul de interior (în unele zone termenii se folosesc invers — confirmați cu echipa).'],
            'pervaz' => ['exterior window sill|window sill', 'appui de fenêtre|bavette', 'külső párkány|külső ablakpárkány', 'vierteaguas', 'davanzale esterno', null, 'Außenfensterbank', 'Pervaz = partea exterioară.'],
            'rulouri' => ['roller shutters|roller shutter', 'volets roulants|volet roulant', 'redőnyök|redőny', 'persianas enrollables', 'tapparelle', 'ролетни щори|ролетки', 'Rollläden|Rollladen', null],
            'jaluzele' => ['blinds|venetian blinds', 'stores|stores vénitiens', 'reluxák|reluxa', 'persianas venecianas|estores', 'veneziane|tende veneziane', 'щори', 'Jalousien|Jalousie', null],
            'geam termopan' => ['insulated glass unit|double glazing|triple glazing', 'double vitrage|triple vitrage', 'hőszigetelő üveg|hőszigetelt üveg', 'doble acristalamiento|vidrio aislante', 'vetrocamera', 'стъклопакет', 'Isolierglas', '„Termopan” e denumire comercială românească; nu se traduce literal.'],
            'sticlă securizată' => ['tempered glass|toughened glass', 'verre trempé', 'edzett üveg', 'vidrio templado', 'vetro temperato', 'закалено стъкло', 'Einscheibensicherheitsglas|ESG', null],
            'punte termică' => ['thermal break|thermal bridge', 'pont thermique|rupture de pont thermique', 'hőhíd', 'puente térmico', 'ponte termico|taglio termico', 'термичен мост', 'Wärmebrücke|thermische Trennung', '„Rupere de punte termică” = thermal break.'],
            'plasă împotriva insectelor' => ['insect screen|fly screen', 'moustiquaire', 'szúnyogháló', 'mosquitera', 'zanzariera', 'мрежа против насекоми', 'Insektenschutz|Fliegengitter', null],
            'pergole' => ['pergolas|pergola', 'pergolas|pergola', 'pergolák|pergola', 'pérgolas', 'pergole|pergola', 'перголи', 'Pergolen|Pergola', null],
            'montaj' => ['installation|fitting', 'pose|installation', 'beépítés|szerelés', 'instalación|montaje', 'posa in opera|installazione|posa', 'монтаж', 'Montage|Einbau', null],
        ];
        foreach ($terms as $ro => [$en, $fr, $hu, $es, $it, $bg, $de, $notes]) {
            TranslationTerm::firstOrCreate(['term' => $ro], [
                'translations' => array_filter(compact('en', 'fr', 'hu', 'es', 'it', 'bg', 'de')),
                'status' => 'proposed', 'notes' => $notes,
            ]);
        }
    }
}

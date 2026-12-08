<?php

namespace Database\Seeders;

use App\Models\GeoCounty;
use App\Models\GeoLocality;
use App\Models\GeoService;
use App\Models\PageTranslation;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Romania's 41 counties + Bucharest (ISO 3166-2:RO codes, development regions, county seats with approximate
 * coordinates), the Mureș localities named in the brief (§20) and the local-SEO services (§20) linked to the
 * existing product pages. Coverage: Mureș = local area (showroom in Târgu Mureș); every other county = projects
 * analysed on request — to be adjusted by the team in Admin › SEO › Zone deservite. Create-only: data edited in the
 * admin is never overwritten.
 */
class GeoSeeder extends Seeder
{
    public const COUNTIES = [
        // code, name, region, seat, lat, lng
        ['AB', 'Alba', 'Centru', 'Alba Iulia', 46.0733, 23.5805],
        ['AR', 'Arad', 'Vest', 'Arad', 46.1866, 21.3123],
        ['AG', 'Argeș', 'Sud-Muntenia', 'Pitești', 44.8565, 24.8692],
        ['BC', 'Bacău', 'Nord-Est', 'Bacău', 46.5670, 26.9146],
        ['BH', 'Bihor', 'Nord-Vest', 'Oradea', 47.0465, 21.9189],
        ['BN', 'Bistrița-Năsăud', 'Nord-Vest', 'Bistrița', 47.1357, 24.4937],
        ['BT', 'Botoșani', 'Nord-Est', 'Botoșani', 47.7486, 26.6694],
        ['BR', 'Brăila', 'Sud-Est', 'Brăila', 45.2692, 27.9575],
        ['BV', 'Brașov', 'Centru', 'Brașov', 45.6427, 25.5887],
        ['B', 'București', 'București-Ilfov', 'București', 44.4268, 26.1025],
        ['BZ', 'Buzău', 'Sud-Est', 'Buzău', 45.1500, 26.8333],
        ['CL', 'Călărași', 'Sud-Muntenia', 'Călărași', 44.2000, 27.3333],
        ['CS', 'Caraș-Severin', 'Vest', 'Reșița', 45.3008, 21.8892],
        ['CJ', 'Cluj', 'Nord-Vest', 'Cluj-Napoca', 46.7712, 23.6236],
        ['CT', 'Constanța', 'Sud-Est', 'Constanța', 44.1598, 28.6348],
        ['CV', 'Covasna', 'Centru', 'Sfântu Gheorghe', 45.8667, 25.7833],
        ['DB', 'Dâmbovița', 'Sud-Muntenia', 'Târgoviște', 44.9254, 25.4567],
        ['DJ', 'Dolj', 'Sud-Vest Oltenia', 'Craiova', 44.3302, 23.7949],
        ['GL', 'Galați', 'Sud-Est', 'Galați', 45.4353, 28.0080],
        ['GR', 'Giurgiu', 'Sud-Muntenia', 'Giurgiu', 43.9037, 25.9699],
        ['GJ', 'Gorj', 'Sud-Vest Oltenia', 'Târgu Jiu', 45.0345, 23.2747],
        ['HR', 'Harghita', 'Centru', 'Miercurea Ciuc', 46.3594, 25.8018],
        ['HD', 'Hunedoara', 'Vest', 'Deva', 45.8833, 22.9000],
        ['IL', 'Ialomița', 'Sud-Muntenia', 'Slobozia', 44.5667, 27.3667],
        ['IS', 'Iași', 'Nord-Est', 'Iași', 47.1585, 27.6014],
        ['IF', 'Ilfov', 'București-Ilfov', 'Buftea', 44.5667, 25.9500],
        ['MM', 'Maramureș', 'Nord-Vest', 'Baia Mare', 47.6567, 23.5850],
        ['MH', 'Mehedinți', 'Sud-Vest Oltenia', 'Drobeta-Turnu Severin', 44.6369, 22.6597],
        ['MS', 'Mureș', 'Centru', 'Târgu Mureș', 46.5425, 24.5575],
        ['NT', 'Neamț', 'Nord-Est', 'Piatra Neamț', 46.9275, 26.3708],
        ['OT', 'Olt', 'Sud-Vest Oltenia', 'Slatina', 44.4300, 24.3711],
        ['PH', 'Prahova', 'Sud-Muntenia', 'Ploiești', 44.9367, 26.0129],
        ['SM', 'Satu Mare', 'Nord-Vest', 'Satu Mare', 47.7900, 22.8900],
        ['SJ', 'Sălaj', 'Nord-Vest', 'Zalău', 47.1911, 23.0572],
        ['SB', 'Sibiu', 'Centru', 'Sibiu', 45.7983, 24.1256],
        ['SV', 'Suceava', 'Nord-Est', 'Suceava', 47.6514, 26.2556],
        ['TR', 'Teleorman', 'Sud-Muntenia', 'Alexandria', 43.9686, 25.3328],
        ['TM', 'Timiș', 'Vest', 'Timișoara', 45.7489, 21.2087],
        ['TL', 'Tulcea', 'Sud-Est', 'Tulcea', 45.1716, 28.7914],
        ['VS', 'Vaslui', 'Nord-Est', 'Vaslui', 46.6407, 27.7276],
        ['VL', 'Vâlcea', 'Sud-Vest Oltenia', 'Râmnicu Vâlcea', 45.1047, 24.3756],
        ['VN', 'Vrancea', 'Sud-Est', 'Focșani', 45.6969, 27.1836],
    ];

    /** Brief §20, in the brief's order. Types from the administrative organisation of Mureș County. */
    public const MURES = [
        ['Târgu Mureș', 'municipiu'], ['Reghin', 'municipiu'], ['Sighișoara', 'municipiu'], ['Sovata', 'oras'],
        ['Luduș', 'oras'], ['Târnăveni', 'municipiu'], ['Iernut', 'oras'], ['Ungheni', 'oras'], ['Livezeni', 'comuna'],
        ['Sângeorgiu de Mureș', 'comuna'], ['Corunca', 'comuna'], ['Cristești', 'comuna'], ['Sâncraiu de Mureș', 'comuna'],
        ['Sântana de Mureș', 'comuna'],
    ];

    /** Brief §20 service list → existing product page (Romanian path) used for links. */
    public const SERVICES = [
        ['Tâmplărie PVC', 'tamplarie-pvc', 'tamplarie-din-pvc'],
        ['Tâmplărie aluminiu', 'tamplarie-aluminiu', 'tamplarie-aluminiu'],
        ['Ferestre termopan', 'ferestre-termopan', 'tamplarie-din-pvc/ferestre'],
        ['Ferestre tripan', 'ferestre-tripan', 'tamplarie-din-pvc/ferestre'],
        ['Uși rezidențiale', 'usi-rezidentiale', 'tamplarie-din-pvc/usi-rezidentiale'],
        ['Uși culisante', 'usi-culisante', 'tamplarie-din-pvc/usi-culisante'],
        ['Pergole bioclimatice', 'pergole-bioclimatice', 'produse-si-servicii/sisteme-umbrire/pergole-bioclimatice'],
        ['Rulouri', 'rulouri', 'produse-si-servicii/sisteme-umbrire/rulouri'],
        ['Sisteme de umbrire', 'sisteme-de-umbrire', 'produse-si-servicii/sisteme-umbrire'],
        ['Balustrade din sticlă', 'balustrade-din-sticla', 'produse-si-servicii/compartimentari-cu-sticla-securizata/balustrade-din-sticla'],
        ['Automatizări', 'automatizari', 'produse-si-servicii/automatizari-si-solutii-antifoc'],
        ['Montaj', 'montaj', 'produse-si-servicii/montaj'],
        ['Consultanță și proiectare', 'consultanta-si-proiectare', 'produse-si-servicii/consultanta-si-proiectare'],
    ];

    public function run(): void
    {
        foreach (self::COUNTIES as [$code, $name, $region, $seat, $lat, $lng]) {
            GeoCounty::firstOrCreate(['code' => $code], [
                'name' => $name, 'slug' => Str::slug($name), 'region' => $region, 'seat' => $seat, 'lat' => $lat, 'lng' => $lng,
                'coverage' => $code === 'MS' ? 'local' : 'on_request',
            ]);
        }
        $ms = GeoCounty::where('code', 'MS')->first();
        foreach (self::MURES as $i => [$name, $type]) {
            GeoLocality::firstOrCreate(['geo_county_id' => $ms->id, 'slug' => Str::slug($name)], [
                'name' => $name, 'type' => $type, 'sort' => $i,
            ] + ($name === 'Târgu Mureș' ? ['lat' => 46.5425, 'lng' => 24.5575] : []));
        }
        foreach (self::SERVICES as $i => [$name, $slug, $path]) {
            if (GeoService::get()->contains(fn ($s) => ($s->slugs['ro'] ?? null) === $slug)) {
                continue;
            }
            GeoService::create([
                'names' => ['ro' => $name], 'slugs' => ['ro' => $slug], 'sort' => $i,
                'page_id' => PageTranslation::where('locale', 'ro')->where('path', $path)->value('page_id'),
            ]);
        }
    }
}

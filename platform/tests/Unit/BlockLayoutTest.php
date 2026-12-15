<?php

namespace Tests\Unit;

use App\Models\Media;
use App\Support\BlockLayout;
use Tests\TestCase;

/** The layout rules, on the block patterns the imported pages actually have. */
class BlockLayoutTest extends TestCase
{
    private function img(int $id): array
    {
        return ['type' => 'image', 'media_id' => $id];
    }

    private function h(string $t, int $level = 2): array
    {
        return ['type' => 'heading', 'text' => $t, 'level' => $level];
    }

    private function p(string $t): array
    {
        return ['type' => 'paragraph', 'text' => $t];
    }

    private function btn(string $t = 'Citește mai mult', string $href = '/x/'): array
    {
        return ['type' => 'button', 'text' => $t, 'href' => $href];
    }

    private function media(array $sizes): array
    {
        $out = [];
        foreach ($sizes as $id => [$w, $h]) {
            $m = new Media;
            $m->id = $id;
            $m->width = $w;
            $m->height = $h;
            $out[$id] = $m;
        }

        return $out;
    }

    private function kinds(array $segments): array
    {
        return array_column($segments, 'kind');
    }

    public function test_product_listing_becomes_cards_with_the_image_beside_each_name(): void
    {
        // I H B H B I I H B  (the old page builder's two-product rows)
        $s = BlockLayout::segments([$this->img(1), $this->h('A', 1), $this->btn(), $this->h('B', 1), $this->btn(), $this->img(2),
            $this->img(3), $this->h('C', 1), $this->btn()]);
        $this->assertSame(['cards'], $this->kinds($s));
        $this->assertSame([1, 2, 3], array_map(fn ($c) => $c['image']['media_id'], $s[0]['items']));
        $this->assertSame(['A', 'B', 'C'], array_map(fn ($c) => $c['heading']['text'], $s[0]['items']));
    }

    public function test_door_catalogue_becomes_a_captioned_gallery_after_the_text(): void
    {
        $s = BlockLayout::segments([$this->h('Uși', 3), $this->p('Text'), $this->img(1), $this->h('INOX 180', 6), $this->img(2), $this->h('INOX 181-M', 6),
            $this->img(3), $this->h('INOX 200', 6), $this->h('Soluții tehnice', 3)]);
        $this->assertSame(['prose', 'gallery', 'prose'], $this->kinds($s));
        $this->assertSame(['INOX 180', 'INOX 181-M', 'INOX 200'], array_column($s[1]['items'], 'caption'));
    }

    public function test_text_and_its_image_sit_side_by_side_alternating(): void
    {
        $long = str_repeat('Profilele din aluminiu cu barieră termică asigură izolare și stabilitate. ', 2);
        $s = BlockLayout::segments([$this->h('Titlu'), $this->p($long), $this->img(1), $this->p($long), $this->img(2), $this->p($long)], $this->media([1 => [800, 600], 2 => [800, 600]]));
        $this->assertSame(['row', 'row', 'prose'], $this->kinds($s));
        $this->assertFalse($s[0]['flip']);
        $this->assertTrue($s[1]['flip']);
    }

    public function test_a_lone_heading_is_not_set_beside_a_picture(): void
    {
        $s = BlockLayout::segments([$this->h('Tipologii'), $this->img(1)], $this->media([1 => [1024, 683]]));
        $this->assertSame(['prose', 'figure'], $this->kinds($s));
    }

    public function test_small_icons_with_short_texts_become_an_advantages_list(): void
    {
        $media = $this->media([1 => [489, 685], 2 => [121, 120], 3 => [121, 120], 4 => [121, 119], 5 => [1024, 683]]);
        $s = BlockLayout::segments([$this->h('MB77HS'), $this->p('Intro'), $this->img(1), $this->h('Beneficii', 3),
            $this->p('Performanta energetica'), $this->img(2), $this->p('Securitate'), $this->img(3), $this->p('Vant'), $this->img(4),
            $this->h('Tipologii'), $this->img(5)], $media);
        $this->assertSame(['row', 'prose', 'features', 'prose', 'figure'], $this->kinds($s));
        $this->assertCount(3, $s[2]['items']);
        $this->assertSame('Performanta energetica', $s[2]['items'][0]['text']);
    }

    public function test_short_paragraphs_under_each_picture_are_its_captions(): void
    {
        $media = $this->media([1 => [800, 300], 2 => [800, 300], 3 => [800, 300]]);
        $s = BlockLayout::segments([$this->p('Lung text despre automatizări'), $this->img(1), $this->p('Motor cu lanț'),
            $this->img(2), $this->p('Motor cu tijă'), $this->img(3), $this->p('Motor desfumare')], $media);
        $this->assertSame(['prose', 'gallery'], $this->kinds($s));
        $this->assertSame(['Motor cu lanț', 'Motor cu tijă', 'Motor desfumare'], array_column($s[1]['items'], 'caption'));
    }

    public function test_nothing_is_lost(): void
    {
        $blocks = [$this->h('A'), $this->p('x'), $this->img(1), $this->img(2), ['type' => 'video', 'src' => 'https://youtu.be/abcdefghijk'],
            $this->h('B', 1), $this->btn(), $this->p('y'), ['type' => 'list', 'items' => ['a']], $this->img(3)];
        $count = 0;
        foreach (BlockLayout::segments($blocks, $this->media([1 => [800, 600], 2 => [800, 600], 3 => [800, 600]])) as $seg) {
            $count += match ($seg['kind']) {
                'prose' => count($seg['blocks']), 'row' => count($seg['text']) + 1, 'figure', 'block' => 1,
                'gallery' => count($seg['items']) + count(array_filter(array_column($seg['items'], 'caption'))),
                'cards' => count($seg['items']) * 2 + count(array_filter(array_column($seg['items'], 'image'))),
                'features' => count($seg['items']) * 2,
            };
        }
        $this->assertSame(count($blocks), $count);
    }
}

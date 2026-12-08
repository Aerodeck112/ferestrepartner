@props(['media', 'sizes' => '100vw', 'alt' => null, 'eager' => false, 'class' => null, 'imgClass' => null, 'max' => 1600, 'decorative' => false])
@php
  /** @var \App\Models\Media $media */
  $alt = $decorative ? '' : ($alt ?? $media->publicAlt());
  $avif = $media->srcset('avif'); $webp = $media->srcset('webp');
@endphp
<picture @class([$class]) @if ($decorative) aria-hidden="true" @endif>
  @if ($avif)<source type="image/avif" srcset="{{ $avif }}" sizes="{{ $sizes }}">@endif
  @if ($webp)<source type="image/webp" srcset="{{ $webp }}" sizes="{{ $sizes }}">@endif
  <img src="{{ $media->fallbackUrl($max) }}" alt="{{ $alt }}" @if ($media->width) width="{{ $media->width }}" height="{{ $media->height }}" @endif
       @class([$imgClass]) loading="{{ $eager ? 'eager' : 'lazy' }}" decoding="{{ $eager ? 'sync' : 'async' }}" @if ($eager) fetchpriority="high" @endif>
</picture>

@if (count($seo->breadcrumbs) > 1)
<nav aria-label="Breadcrumb">
  <ol class="breadcrumbs">
    @foreach ($seo->breadcrumbs as $i => $c)
      <li>@if ($loop->last)<span aria-current="page">{{ $c['name'] }}</span>@else<a href="{{ $c['url'] }}">{{ $c['name'] }}</a>@endif</li>
    @endforeach
  </ol>
</nav>
@endif

{{-- Line icons for the product range (drawn for this site; 48×48, stroke = currentColor). $name --}}
<svg class="range-icons__svg" viewBox="0 0 48 48" width="52" height="52" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
@switch($name)
  @case('window')
    <rect x="8" y="5" width="32" height="36" rx="1"/><path d="M24 5v36"/><rect x="11.5" y="8.5" width="9" height="29"/><rect x="27.5" y="8.5" width="9" height="29"/><path d="M18.5 21v5M29.5 21v5M5 43.5h38"/>
    @break
  @case('door')
    <path d="M12 43V5h24v38"/><rect x="16" y="9" width="16" height="30"/><path d="M20.5 13v14M27.5 22v6M7 43.5h34"/>
    @break
  @case('sliding')
    <rect x="4" y="8" width="40" height="32" rx="1"/><rect x="7.5" y="11.5" width="18" height="25"/><rect x="22.5" y="13.5" width="18" height="21"/><path d="M29 24h7m-2.5-2.5L36 24l-2.5 2.5M19 24h-7m2.5-2.5L12 24l2.5 2.5"/>
    @break
  @case('shutter')
    <rect x="6" y="5" width="36" height="8" rx="1"/><path d="M9 13v30M39 13v30M9 18h30M9 23h30M9 28h30M9 33h30M9 37.5h30"/><path d="M24 37.5v3"/>
    @break
  @case('pvc')
    <path d="M9 7h26v34H9z"/><path d="M9 16h26M9 26h26M19 7v34M28 16v10"/><path d="M35 11h5v26h-5"/><path d="M40 15h3M40 33h3"/>
    @break
  @case('alu')
    <path d="M7 7h12v34H7zM29 7h12v34H29z"/><path d="M11 12h4v24h-4zM33 12h4v24h-4z"/><path d="M19 15h10M19 19h10M19 29h10M19 33h10"/>
    @break
  @case('glass')
    <path d="M4 5h40M4 43h40"/><rect x="7" y="8" width="10" height="32"/><rect x="19" y="8" width="10" height="32"/><rect x="31" y="8" width="10" height="32"/><path d="M10 17l4-4M22 25l4-4M34 33l4-4"/>
    @break
  @case('automation')
    <circle cx="20" cy="28" r="9"/><circle cx="20" cy="28" r="3.5"/><path d="M20 15v3.5M20 37.5V41M7 28h3.5M29.5 28H33M10.8 18.8l2.5 2.5M26.7 34.7l2.5 2.5M10.8 37.2l2.5-2.5M26.7 21.3l2.5-2.5"/><path d="M33 13a6 6 0 0 1 6 6M33 6.5A12.5 12.5 0 0 1 45.5 19"/>
    @break
@endswitch
</svg>

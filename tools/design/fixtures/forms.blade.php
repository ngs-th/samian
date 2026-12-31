{{-- Negative control for design_check.py: every rule must flag at least one line here. Do not copy into resources. --}}
<p class="text-text-primary text-red-500">palette</p>
<p class="text-[#ff0000]">raw</p>
<flux:badge color="red">flux</flux:badge>
<p style="color: red">inline</p>
<p class="sm:p-2">breakpoint</p>
<div class="shadow-lg!">shadow</div>
<button type="button">raw control</button>
<p class="text-[12px]">size</p>
<svg fill="#ff0000"></svg>

<span class="text-[rgba(0,0,0,.5)] [color:#f00] shadow-red-500 max-xl:hidden shadow-2xs text-[.8rem]"></span>
<span style='color:#f00'></span>
<flux:badge color='red'>x</flux:badge>
<script>el.style.color='#ff0000'</script>
<span style="font-family:'Sarabun'; color:#fff"></span>
<span style="color: {{ $a ? '#000' : '#fff' }}"></span>
<svg><path fill="{{ $a ? '#fff' : 'none' }}"/></svg>
<script>el.style.background='#ff0000'</script>
<span class="shadow-[0_0_4px_#000] drop-shadow-lg"></span>
@style(['color: #fff' => $a])
<style>.probe { color: #000; }</style>
<span style="font-size:11px"></span>
<span class="font-[Arial]"></span>
<span style="font: 11px Arial"></span>
<script>el.style.fontSize='11px'</script>
@style(['display:none' => in_array($x, [1]), 'color: #fff' => $b])
<span class="drop-shadow-none"></span>

<span class="text-fuchsia-500"></span> {{-- expect: palette-color --}}
<span class="text-mauve-500"></span> {{-- expect: palette-color --}}
<span class="text-olive-500"></span> {{-- expect: palette-color --}}
<span class="text-mist-500"></span> {{-- expect: palette-color --}}
<span class="text-taupe-500"></span> {{-- expect: palette-color --}}
<span style="color:oklch(60% 0.2 30)"></span> {{-- expect: inline-color --}}
<span class="shadow-inner"></span> {{-- expect: shadow-gradient --}}
<span class="inset-shadow-sm"></span> {{-- expect: shadow-gradient --}}
<span class="bg-radial"></span> {{-- expect: shadow-gradient --}}
<span style="box-shadow: 0 0 4px currentColor"></span> {{-- expect: shadow-gradient --}}
<flux:callout variant="warning">x</flux:callout> {{-- expect: callout-tone --}}
<flux:callout variant="danger" data-info :heading="$a->b">x</flux:callout> {{-- expect: callout-tone --}}
<span style="color: color-mix(in oklab, currentColor 20%, transparent)"></span> {{-- expect: inline-color --}}
<span class="bg-[color-mix(in_oklab,currentColor,transparent)]"></span> {{-- expect: raw-color --}}
<span class="text-(--color-white)"></span> {{-- expect: palette-color --}}
<x-flux::callout>x</x-flux::callout> {{-- expect: callout-tone --}}
<flux:callout data-info :variant="'danger'">x</flux:callout> {{-- expect: callout-tone --}}
<flux:badge :href="route('x', ['t' => $t->id])" color="red">x</flux:badge> {{-- expect: flux-color --}}
<x-flux::badge color="red">x</x-flux::badge> {{-- expect: flux-color --}}
<span class="bg-(--color-red-500)"></span> {{-- expect: palette-color --}}
<span class="inset-ring-red-500"></span> {{-- expect: palette-color --}}
<span class="text-negative/30"></span> {{-- expect: token-opacity --}}
<span class="min-md:flex"></span> {{-- expect: breakpoint --}}
<script>document.createElement('button')</script> {{-- expect: raw-control --}}
<flux:badge {{ $attributes->class('x') }} color="red">x</flux:badge> {{-- expect: flux-color --}}
<span class="ring-offset-action/30"></span> {{-- expect: token-opacity --}}
<span class="text-(--color-negative)/30"></span> {{-- expect: token-opacity --}}
<span class="not-md:hidden"></span> {{-- expect: breakpoint --}}
<span class="border-bs-red-500"></span> {{-- expect: palette-color --}}
<span class="border-be-negative/30"></span> {{-- expect: token-opacity --}}
<span class="text-(--color-text-secondary)/[0.5]"></span> {{-- expect: token-opacity --}}
<span class="text-[var(--color-info)]/[.3]"></span> {{-- expect: token-opacity --}}

<div style="content: 'test'; font-size: 12px">mixed quotes</div> <!-- expect: raw-type -->
<div style='content: "test"; font-family: serif'>mixed quotes</div> <!-- expect: raw-type -->

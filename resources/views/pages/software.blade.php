{{-- Server software of an existing server is in Simplify Toolkit; Server Maker only makes new servers. --}}
@php($plugins = $this->pluginsUrl())
<x-filament-panels::page>
    <div class="smk-toolkit-needed" data-toolkit-needed>
        <p class="smk-toolkit-needed-text">{{ __('simplify-servermaker::maker.software.toolkit.needed') }}</p>
        @if ($plugins)
            <p class="smk-toolkit-needed-help">{{ __('simplify-servermaker::maker.software.toolkit.only_new') }}</p>
            <div>
                <x-filament::button tag="a" :href="$plugins" icon="tabler-plug">{{ __('simplify-servermaker::maker.software.toolkit.install') }}</x-filament::button>
            </div>
        @else
            <p class="smk-toolkit-needed-help">{{ __('simplify-servermaker::maker.software.toolkit.ask') }}</p>
        @endif
    </div>
    <style>
        .smk-toolkit-needed { display: flex; flex-direction: column; gap: .75rem; padding: 1.25rem; border: 1px solid var(--ps-line, rgb(0 0 0 / .1)); border-radius: var(--ps-radius-lg, .75rem); }
        .dark .smk-toolkit-needed { border-color: var(--ps-line, rgb(255 255 255 / .1)); }
        .smk-toolkit-needed p { margin: 0; overflow-wrap: anywhere; }
        .smk-toolkit-needed-text { font-size: 1rem; }
        .smk-toolkit-needed-help { color: var(--ps-muted, var(--gray-500)); font-size: .875rem; }
    </style>
</x-filament-panels::page>

{{-- Update pack (Server software on a modpack server): the pack, the newest version and one button; while it runs,
     the steps. The button opens the Filament action (simplifyUpdatePack), so the confirmation is Filament's own modal. --}}
@php
    $t = fn (string $key, array $replace = []) => __('simplify-servermaker::maker.pack_update.'.$key, $replace);
    $newer = $pack !== null && \Simplify\ServerMaker\Software\PackUpdate::newer($pack);
    $newestLabel = $pack !== null && $pack['newest'] !== null ? ($pack['versions'][$pack['newest']] ?? $pack['newest']) : null;
    $stages = ['stopping', 'backup', 'installing', 'starting'];
    $stage = $progress['stage'] ?? null;
    $recent = $progress !== null && time() - (int) ($progress['since'] ?? 0) < 900;
@endphp
<div class="smk smk-pack-root" @if ($running) wire:poll.5s @endif>
    <section class="smk-pack" data-pack-update aria-label="{{ $pack['title'] ?? '' }}">
        <span class="smk-pack-icon" aria-hidden="true"><x-filament::icon icon="tabler-packages" /></span>
        <div class="smk-pack-text">
            <strong>{{ $pack['title'] ?? '' }}</strong>
            @if ($running)
                <span>{{ $t('running', ['version' => $progress['label']]) }}</span>
            @elseif ($newer)
                <span>{{ $t('installed', ['version' => $pack['installed_label']]) }} · <b class="smk-pack-new">{{ $t('newer', ['version' => $newestLabel]) }}</b></span>
            @elseif ($pack['installed_label'] ?? null)
                <span>{{ $t('installed', ['version' => $pack['installed_label']]) }} · {{ $t('up_to_date') }}</span>
            @endif
        </div>
        @unless ($running)
            <button type="button" @class(['smk-btn', 'smk-create' => $newer]) wire:click="{{ $action->getLivewireClickHandler() }}" wire:loading.attr="disabled" @disabled($action->isDisabled())>
                <x-filament::icon icon="tabler-refresh" />
                <span>{{ $newer ? $t('update_to', ['version' => $newestLabel]) : $t('update_pack') }}</span>
            </button>
        @endunless
    </section>
    @if ($running)
        <ol class="smk-pack-steps" aria-live="polite">
            @foreach ($stages as $index => $name)
                @php
                    $at = array_search($stage, $stages, true);
                    $state = $at === false ? 'done' : ($index < $at ? 'done' : ($index === $at ? 'now' : 'next'));
                @endphp
                @continue($name === 'starting' && ! ($progress['restart'] ?? true))
                <li data-state="{{ $state }}">
                    <x-filament::icon :icon="$state === 'done' ? 'tabler-circle-check' : ($state === 'now' ? 'tabler-loader-2' : 'tabler-circle')" />
                    <span>{{ $t('step_'.$name, ['version' => $progress['label']]) }}</span>
                </li>
            @endforeach
        </ol>
        <p class="smk-pack-help">{{ $t('leave') }}</p>
    @elseif ($stage === 'done' && $recent)
        <p class="smk-pack-help smk-pack-ok" role="status">{{ $t('done', ['pack' => $progress['title'], 'version' => $progress['label']]) }}</p>
    @elseif ($stage === 'failed' && $recent)
        <p class="smk-pack-help smk-pack-failed" role="status">{{ $t('failed.'.($progress['reason'] ?? 'error'), ['pack' => $progress['title']]) }}</p>
    @else
        <p class="smk-pack-help">{{ $t('help') }}</p>
    @endif
</div>

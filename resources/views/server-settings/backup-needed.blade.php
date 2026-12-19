{{-- Other software needs a successful backup from the last 30 minutes: the button to make one, right here. --}}
<div class="smk-backup-needed" data-backup-needed @if ($running) wire:poll.5s @endif>
    <x-filament::icon icon="tabler-database-exclamation" class="smk-notice-icon" />
    <span>{{ $running ? __('simplify-servermaker::maker.pack_update.backup_running') : $message }}</span>
    @unless ($running)
        <button type="button" class="smk-btn" wire:click="{{ $action->getLivewireClickHandler() }}" wire:loading.attr="disabled" @disabled($action->isDisabled())>
            <x-filament::icon icon="tabler-database-plus" />
            <span>{{ __('simplify-servermaker::maker.pack_update.create_backup') }}</span>
        </button>
    @endunless
</div>

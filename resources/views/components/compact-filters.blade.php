@once
    @push('styles')
        <style>
            .aq-filter-panel { container-type: inline-size; }
            .aq-filters {
                display: grid;
                grid-template-columns: minmax(0, 1fr);
                gap: 10px;
                align-items: end;
                padding: 12px 16px;
            }
            .aq-filters > div { min-width: 0; }
            .aq-filters .aq-label { display: block; margin-bottom: 4px; font-size: 12px; line-height: 16px; }
            .aq-filters .aq-input, .aq-filters .aq-button-primary, .aq-filters .aq-button-secondary {
                min-width: 0; height: 36px; min-height: 36px; font-size: 12px; line-height: 16px;
                padding-block: 0;
            }
            .aq-filters .aq-input { width: 100%; padding-left: 10px; text-overflow: ellipsis; }
            .aq-filters .aq-filter-actions { display: flex; gap: 8px; }
            .aq-filters .aq-filter-actions > * { padding-inline: 12px; white-space: nowrap; }
            @container (max-width: 539px) {
                .aq-filters .aq-input { font-size: 16px; }
                .aq-filters .aq-input, .aq-filters .aq-filter-actions > * { height: 44px; }
                .aq-filters .aq-filter-actions > * { flex: 1; font-size: 14px; }
            }
            @container (min-width: 540px) {
                .aq-filters { grid-template-columns: repeat(2, minmax(0, 1fr)); }
                .aq-filters--activity-logs .aq-filter-actions,
                .aq-filters--correction-requests > div:first-child,
                .aq-filters--correction-requests .aq-filter-actions { grid-column: span 2; }
                .aq-filter-actions { justify-content: flex-end; }
            }
            @container (min-width: 640px) {
                .aq-filters--correction-requests { grid-template-columns: repeat(3, minmax(0, 1fr)); }
                .aq-filters--correction-requests > div:first-child,
                .aq-filters--correction-requests .aq-filter-actions { grid-column: auto; }
            }
            @container (min-width: 720px) {
                .aq-filters--employees {
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                }
                .aq-filters--activity-logs { grid-template-columns: 1.3fr 1fr 1.2fr 1fr; }
            }
            @container (min-width: 1000px) {
                .aq-filters--correction-requests { grid-template-columns: 1.8fr 1fr 1.25fr 130px 130px auto; }
            }
            @container (min-width: 1050px) {
                .aq-filters--employees {
                    grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1.15fr) minmax(0, 1fr) auto;
                }
            }
            @container (min-width: 1110px) {
                .aq-filters--activity-logs { grid-template-columns: 1.55fr 1fr 1.35fr 1.1fr 130px 130px auto; }
                .aq-filters--activity-logs .aq-filter-actions { grid-column: auto; }
            }
        </style>
    @endpush
@endonce

<div class="aq-filter-panel">
    {{ $slot }}
</div>

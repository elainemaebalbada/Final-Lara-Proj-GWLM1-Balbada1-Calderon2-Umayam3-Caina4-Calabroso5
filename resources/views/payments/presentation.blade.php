@once
    @push('styles')
        <style>
            #main-content .aq-payment-page { min-width: 0; font-size: 12px; line-height: 1.5; }
            #main-content .aq-payment-detail { max-width: 900px; margin-inline: auto; }
            #main-content .aq-payment-page .aq-payment-tabs a { font-size: 12px; line-height: 18px; }
            #main-content .aq-payment-page .aq-payment-heading {
                background: #cce3df; border-bottom: 1px solid #b8d3ce;
                color: #0f172a; font-size: 15px; line-height: 22px;
                padding: 12px 16px; font-weight: 600;
            }
            #main-content .aq-payment-page .aq-payment-link {
                color: #0f766e; text-decoration: none; font-weight: 600;
            }
            #main-content .aq-payment-page .aq-payment-link:hover { color: #134e4a; }
            #main-content .aq-payment-page .aq-payment-table :is(th, td):not([colspan]) { text-align: left; }
            #main-content .aq-payment-page .aq-payment-table td[colspan] { text-align: center; }
            #main-content .aq-payment-page .aq-payment-table .aq-payment-link { white-space: nowrap; }
            #main-content .aq-payment-page .aq-status-badge { font-size: 11px; line-height: 16px; padding: 2px 8px; }
            #main-content .aq-payment-page .aq-label { font-size: 12px; line-height: 16px; margin-bottom: 4px; }
            #main-content .aq-payment-page .aq-payment-form > div { min-width: 0; }
            #main-content .aq-payment-page :is(.aq-button-primary, .aq-button-secondary) {
                min-height: 36px; font-size: 12px; line-height: 16px; padding: 8px 12px;
            }
            #main-content .aq-payment-page .aq-payment-form :is(input:not([type="hidden"], [type="checkbox"]),select) {
                min-height: 36px; height: 36px; font-size: 12px; line-height: 18px; padding-block: 0;
            }
            #main-content .aq-payment-page .aq-payment-form textarea { min-height: 64px; font-size: 12px; line-height: 18px; }
            #main-content .aq-payment-page .aq-payment-form input[type="checkbox"] { width: 15px; height: 15px; flex-shrink: 0; }
            #main-content .aq-payment-page .aq-payment-form .aq-allocation-choice { font-size: 12px; }
            @container (min-width: 540px) {
                .aq-filters--payment-history .aq-filter-actions { grid-column: 1 / -1; }
                .aq-filters.aq-filters--payment-owner { grid-template-columns: minmax(0, 1fr) auto; }
            }
            @container (min-width: 720px) {
                .aq-filters.aq-filters--payment-history { grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr) auto; }
                .aq-filters--payment-history .aq-filter-actions { grid-column: auto; }
            }
            @media (max-width: 639px) {
                #main-content .aq-payment-page :is(.aq-button-primary, .aq-button-secondary) { min-height: 44px; }
                #main-content .aq-payment-page .aq-payment-form :is(input:not([type="hidden"], [type="checkbox"]),select,textarea),
                #main-content .aq-payment-page .aq-filters .aq-input { font-size: 16px; }
                #main-content .aq-payment-page .aq-payment-form :is(input:not([type="hidden"], [type="checkbox"]),select) { height: 44px; }
            }
        </style>
    @endpush
@endonce

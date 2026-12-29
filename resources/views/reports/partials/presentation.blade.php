@once
    @push('styles')
        <style>
            #main-content .aq-financial-reports { min-width: 0; font-size: 12px; line-height: 1.5; }
            #main-content .aq-financial-reports .aq-financial-tabs a { font-size: 12px; line-height: 18px; }
            #main-content .aq-financial-reports .aq-financial-heading {
                background: #cce3df; border-bottom: 1px solid #b8d3ce;
                padding: 12px 16px; color: #0f172a; font-size: 15px; font-weight: 600; line-height: 22px;
            }
            #main-content .aq-financial-reports .aq-financial-actions :is(.aq-button-primary,.aq-button-secondary) {
                min-height: 36px; padding: 7px 12px; font-size: 12px; line-height: 16px;
            }
            #main-content .aq-financial-reports .aq-financial-table :is(th,td):not([colspan]) { text-align: left; }
            #main-content .aq-financial-reports .aq-financial-table td[colspan] { text-align: center; }
            #main-content .aq-financial-reports .aq-financial-table :is(th,td).aq-financial-number {
                text-align: left; font-variant-numeric: tabular-nums; white-space: nowrap;
            }
            #main-content .aq-financial-reports .aq-financial-table th { white-space: normal; }
            #main-content .aq-financial-reports .aq-financial-table td { overflow-wrap: anywhere; }
            #main-content .aq-financial-reports .aq-financial-table .aq-status-badge { font-size: 11px; line-height: 16px; padding: 2px 8px; }
            #main-content .aq-financial-reports .aq-filters > label { min-width: 0; }
            @container (min-width: 540px) {
                .aq-filters--financial .aq-filter-actions { grid-column: 1 / -1; }
            }
            @container (min-width: 780px) {
                .aq-filters.aq-filters--financial { grid-template-columns: repeat(3, minmax(0, 1fr)); }
                .aq-filters--financial .aq-filter-actions { grid-column: -2 / -1; }
            }
            @container (min-width: 1080px) {
                .aq-filters.aq-filters--financial { grid-template-columns: repeat(4, minmax(0, 1fr)); }
            }
            @container (min-width: 1350px) {
                .aq-filters.aq-filters--financial { grid-template-columns: repeat(5, minmax(0, 1fr)); }
            }
            @media (max-width: 639px) {
                #main-content .aq-financial-reports .aq-financial-actions :is(.aq-button-primary,.aq-button-secondary) { min-height: 44px; }
            }
        </style>
    @endpush
@endonce

@once
    @push('styles')
        <style>
            .aq-records { container-type: inline-size; min-width: 0; }
            .aq-records .aq-field-label { display: none; }
            .aq-records table { overflow-wrap: anywhere; }
            @container (max-width: 1049px) {
                .aq-list, .aq-list tbody { display: block; min-width: 0; width: 100%; }
                .aq-list colgroup { display: none; }
                .aq-list thead {
                    position: absolute; width: 1px; height: 1px; padding: 0;
                    clip-path: inset(50%); overflow: hidden; white-space: nowrap;
                }
                .aq-list tbody {
                    display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 21rem), 1fr));
                    padding: 12px; gap: 12px; background: #f8fafc;
                }
                .aq-list tbody > tr {
                    display: flex; flex-direction: column; min-width: 0; padding: 14px;
                    border: 1px solid #e2e8f0; border-radius: 12px; background: white;
                }
                .aq-list tbody td {
                    display: block; min-width: 0; padding: 9px 0; text-align: left;
                    white-space: normal; font-size: 13px; line-height: 1.45; overflow-wrap: anywhere;
                }
                .aq-list tbody td:first-child { padding-top: 0; }
                .aq-list tbody td:last-child { padding-bottom: 0; }
                .aq-list tbody td + td { border-top: 1px solid #f1f5f9; }
                .aq-list td .aq-field-label {
                    display: block; color: #475569; font-size: 11px; line-height: 16px;
                    font-weight: 600; letter-spacing: .04em; margin-bottom: 4px; text-transform: uppercase;
                }
                .aq-list td :is(p, div, span) { min-width: 0; overflow-wrap: anywhere; }
                .aq-list td .whitespace-nowrap { white-space: normal; }
                .aq-list td.aq-record-action { margin-top: auto; }
                .aq-list td.aq-record-action a {
                    display: flex; align-items: center; justify-content: center; gap: 6px;
                    width: 100%; min-height: 44px; font-size: 14px; border-radius: 8px;
                    color: #115e59; border: 1px solid #99f6e4; background: #f0fdfa;
                }
                .aq-list td.aq-record-action a:hover { background: #ccfbf1; }
            }
            @container (max-width: 599px) {
                .aq-comparison, .aq-comparison tbody, .aq-comparison tbody tr,
                .aq-comparison tbody td { display: block; width: 100%; min-width: 0; }
                .aq-comparison thead { position: absolute; clip-path: inset(50%); width: 1px; height: 1px; overflow: hidden; }
                .aq-comparison tbody td { padding: 10px 16px; overflow-wrap: anywhere; }
                .aq-comparison tbody td:first-child { background: #f8fafc; }
                .aq-comparison tbody td:last-child { background: #f0fdfa; color: #115e59; }
                .aq-comparison td .aq-field-label { display: block; margin-bottom: 4px; font-weight: 600; color: #475569; }
            }
        </style>
    @endpush
@endonce

<div class="aq-records">
    {{ $slot }}
</div>

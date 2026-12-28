<x-compact-filters>

    <fieldset disabled
              class="aq-filters min-w-0
              {{ $activeTab === 'collections'
                  ? 'aq-filters--reports-collections'
                  : ($activeTab === 'reconciliation'
                      ? 'aq-filters--reports-reconciliation'
                      : 'aq-filters--reports-cutoff') }}">

        @if (in_array(
            $activeTab,
            ['collections', 'reconciliation'],
            true
        ))

            <div>

                <label for="date_from" class="aq-label">
                    From
                </label>

                <input id="date_from"
                       type="date"
                       class="aq-input w-full
                              disabled:bg-slate-50">

            </div>

            <div>

                <label for="date_to" class="aq-label">
                    Through
                </label>

                <input id="date_to"
                       type="date"
                       class="aq-input w-full
                              disabled:bg-slate-50">

            </div>

            <div>

                <label for="collector" class="aq-label">
                    Collector
                </label>

                <select id="collector"
                        class="aq-input w-full
                               disabled:bg-slate-50">

                    <option>
                        {{ $collectorOnly
                            ? 'My collections'
                            : 'All collectors' }}
                    </option>

                </select>

            </div>

            <div>

                <label for="channel" class="aq-label">
                    Payment Channel
                </label>

                <select id="channel"
                        class="aq-input w-full
                               disabled:bg-slate-50">

                    <option>All channels</option>
                    <option>Cash</option>
                    <option>E-wallet</option>
                    <option>Bank transfer</option>

                </select>

            </div>

            @if ($activeTab === 'collections')

                <div>

                    <label for="group_by"
                           class="aq-label">
                        Group By
                    </label>

                    <select id="group_by"
                            class="aq-input w-full
                                   disabled:bg-slate-50">

                        <option>Day</option>
                        <option>Month</option>
                        <option>Year</option>

                    </select>

                </div>

            @endif

        @else

            <div>

                <label for="cutoff_date"
                       class="aq-label">
                    As Of Date
                </label>

                <input id="cutoff_date"
                       type="date"
                       class="aq-input w-full
                              disabled:bg-slate-50">

            </div>

        @endif

        <div class="aq-filter-actions">

            <button type="button"
                    class="aq-button-primary">
                Apply Filters
            </button>

            <button type="button"
                    class="aq-button-secondary">
                Reset
            </button>

        </div>

    </fieldset>

</x-compact-filters>

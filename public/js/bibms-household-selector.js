(function () {
    'use strict';

    var nameOrder = new Intl.Collator('en', { numeric: true, sensitivity: 'base' });

    document.querySelectorAll('[data-household-selector]').forEach(function (container) {
        var controls = container.querySelector('[data-household-search-controls]');
        var search = container.querySelector('[data-household-search]');
        var select = container.querySelector('[data-household-options]');
        var status = container.querySelector('[data-household-search-status]');
        if (!controls || !search || !select || !status) return;

        var timer;
        var activeRequest;
        var version = 0;
        var placeholder = select.options[0].textContent;
        controls.hidden = false;

        function option(value, label) {
            var element = document.createElement('option');
            element.value = String(value);
            element.textContent = label;
            return element;
        }

        function groupedOptions(households) {
            var groups = new Map();
            households.forEach(function (household) {
                if (!groups.has(household.purok)) groups.set(household.purok, []);
                groups.get(household.purok).push(household);
            });

            return Array.from(groups.keys()).sort(nameOrder.compare).map(function (purok) {
                var group = document.createElement('optgroup');
                group.label = purok;
                groups.get(purok).sort(function (left, right) {
                    return nameOrder.compare(left.label, right.label) || left.id - right.id;
                }).forEach(function (household) {
                    group.append(option(household.id, household.label));
                });
                return group;
            });
        }

        function prepareSearch() {
            clearTimeout(timer);
            if (activeRequest) activeRequest.abort();
            version += 1;
            select.removeAttribute('aria-busy');
            status.textContent = 'Searching households…';
            return version;
        }

        async function loadResults(requestVersion) {
            if (requestVersion !== version) return;
            var controller = new AbortController();
            activeRequest = controller;
            var timeout = setTimeout(function () { controller.abort(); }, 10000);
            select.setAttribute('aria-busy', 'true');

            try {
                var url = new URL(container.dataset.householdSearchUrl, window.location.href);
                url.searchParams.set('q', search.value.trim());
                var response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: controller.signal,
                });
                if (!response.ok) throw new Error('Household search failed');
                var data = await response.json();
                if (requestVersion !== version) return;
                if (!Array.isArray(data.households) || !data.households.every(function (household) {
                    return household && Number.isSafeInteger(household.id) && household.id > 0
                        && typeof household.label === 'string' && typeof household.purok === 'string';
                })) throw new Error('Invalid household results');

                var selectedId = select.value;
                var selected = Array.from(select.options).find(function (item) { return item.value === selectedId; });
                var pinned = selectedId && selected && !data.households.some(function (household) { return String(household.id) === selectedId; });
                var households = data.households.slice();
                if (pinned) {
                    households.push({
                        id: Number(selectedId),
                        label: selected.textContent,
                        purok: selected.parentElement?.label || 'Selected household',
                    });
                }
                select.replaceChildren(option('', placeholder), ...groupedOptions(households));
                select.value = selectedId;

                var count = data.households.length;
                status.textContent = count === 0
                    ? 'No matching households. Try a different household number, purok, or resident name.'
                    : count + (count === 1 ? ' household found.' : ' households found.');
                if (data.has_more) status.textContent += ' Keep typing to narrow the results.';
                if (pinned) status.textContent += ' Your selected household is kept in the list.';
            } catch {
                if (requestVersion === version) {
                    status.textContent = 'Could not load households. Try searching again or refresh the page. Your selection has been kept.';
                }
            } finally {
                clearTimeout(timeout);
                if (requestVersion === version) {
                    activeRequest = null;
                    select.removeAttribute('aria-busy');
                }
            }
        }

        search.addEventListener('input', function () {
            var requestVersion = prepareSearch();
            timer = setTimeout(function () { loadResults(requestVersion); }, 250);
        });
        search.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter') return;
            event.preventDefault();
            loadResults(prepareSearch());
        });
    });
}());

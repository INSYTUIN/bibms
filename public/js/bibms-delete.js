(function () {
    'use strict';
    document.querySelectorAll('[data-delete-selection]').forEach(function (form) {
        var controls = form.closest('[data-delete-controls]');
        var enable = controls.querySelector('[data-delete-enable]');
        var cancel = form.querySelector('[data-delete-cancel]');
        var menu = controls.querySelector('[data-delete-menu]');
        var summary = menu.querySelector('summary');
        var all = form.querySelector('[data-delete-select-all]');
        var count = form.querySelector('[data-delete-count]');
        var submit = form.querySelector('[data-delete-selected]');
        var items = Array.from(document.querySelectorAll('[data-delete-item]')).filter(function (item) {
            return item.form === form && !item.disabled;
        });
        var sections = Array.from(document.querySelectorAll('[data-delete-for]')).filter(function (section) {
            return section.getAttribute('data-delete-for') === form.id;
        });
        var selecting = false;

        function selectedCount() {
            return items.filter(function (item) { return item.checked; }).length;
        }

        function update() {
            var selected = selectedCount();
            all.checked = items.length > 0 && selected === items.length;
            all.indeterminate = selected > 0 && selected < items.length;
            all.disabled = items.length === 0;
            enable.disabled = items.length === 0;
            count.textContent = selected + ' selected';
            submit.disabled = !selecting || selected === 0;
        }

        function setMode(active) {
            selecting = active && items.length > 0;
            if (!selecting) {
                items.forEach(function (item) { item.checked = false; });
            }
            form.hidden = !selecting;
            sections.forEach(function (section) { section.hidden = !selecting; });
            enable.textContent = selecting ? 'Exit selection mode' : 'Select records';
            enable.setAttribute('aria-expanded', selecting ? 'true' : 'false');
            update();
        }

        enable.addEventListener('click', function () {
            setMode(!selecting);
            menu.open = false;
            if (selecting) {
                items[0].focus();
            } else {
                summary.focus();
            }
        });
        cancel.addEventListener('click', function () {
            setMode(false);
            summary.focus();
        });
        all.addEventListener('change', function () {
            if (selecting) {
                items.forEach(function (item) { item.checked = all.checked; });
            }
            update();
        });
        items.forEach(function (item) { item.addEventListener('change', update); });
        form.addEventListener('submit', function (event) {
            if (!selecting || selectedCount() === 0) {
                event.preventDefault();
            }
        });
        window.addEventListener('pageshow', function () { setMode(selecting); });
        setMode(false);
    });
}());
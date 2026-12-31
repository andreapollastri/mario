/* Only change what is visible. The server still validates and saves the existing plan fields. */
(function () {
    'use strict';

    var form = document.querySelector('[data-backup-plan]');
    if (!form) return;
    var destination = form.querySelector('#plan-connection');
    var keep = form.querySelector('[type=checkbox][name=keep_local]');
    var enabled = form.querySelector('[type=checkbox][name=enabled]');
    var rows = Array.from(form.querySelectorAll('.rules tbody tr'));
    var add = form.querySelector('[data-add-rule]');

    function frequency(row) {
        return row.querySelector('select');
    }

    function update() {
        var remote = destination && destination.value !== '';
        form.querySelectorAll('[data-remote-options]').forEach(function (field) { field.hidden = !remote; });
        form.querySelector('[data-remote-only]').hidden = !remote || keep.checked;
        var active = rows.filter(function (row) { return !row.hidden; });
        add.hidden = active.length === rows.length;
        active.forEach(function (row) {
            row.querySelector('[data-remove-rule]').hidden = active.length === 1;
        });
        form.querySelector('[data-hourly]').hidden = !active.some(function (row) {
            return frequency(row).value === 'hourly';
        });
        var count = active.filter(function (row) { return frequency(row).value; }).length;
        var summary = count === 0 ? 'Choose at least one frequency.' : count + (count === 1 ? ' frequency' : ' frequencies');
        if (count && destination) {
            summary += ' · ' + (remote ? destination.selectedOptions[0].textContent.split(' — ')[0] : 'This server only');
            if (remote && keep.checked) summary += ' + local copy';
        }
        form.querySelector('[data-plan-status]').textContent = enabled.checked
            ? summary : 'Saving will turn off automatic backups. Existing copies keep their expiry dates.';
    }

    rows.forEach(function (row, index) {
        row.hidden = index > 0 && !frequency(row).value;
        row.querySelector('[data-remove-rule]').addEventListener('click', function () {
            frequency(row).value = '';
            row.querySelector('input[type=number]').value = '';
            row.hidden = true;
            update();
            add.focus();
        });
    });
    add.addEventListener('click', function () {
        var row = rows.find(function (item) { return item.hidden; });
        row.hidden = false;
        update();
        frequency(row).focus();
    });
    form.addEventListener('change', update);
    update();
})();

<?php

return [
    'path' => '/docs/data/',
    'title' => 'The data browser',
    'nav' => 'Data and SQL',
    'description' => 'Browse and edit MariaDB rows in the panel: search and filters, foreign keys you can follow, JSON and binary cells, CSV import and export, a structure editor, an ER diagram and an SQL console.',
    'lead' => 'Look at the data and change it without leaving the panel — with the rights of your role, and nothing beyond this database.',
    'og' => ['title' => 'Rows, structure, {diagram}, SQL', 'kicker' => 'Docs · Databases'],
    'body' => function () { ?>

<?= clips(['data'], ['caption' => 'Rows, one row, the diagram and the console, on the sample shop of the demo.']) ?>

<h2 id="rows">Rows</h2>
<?= shot('rows', 'The customers table: a list of tables on the left, a search box, filters, and the rows with a column header for each type') ?>
<ul>
  <li><strong>Search</strong> looks in every text column; <strong>Add a filter</strong> compares one column: is, is not, contains, greater, empty… Click a column to sort by it.</li>
  <li><strong>Foreign keys are links.</strong> From an order to its customer, and from a customer to everything that points at them.</li>
  <li><strong>A row</strong> opens on a page of its own, with long texts, JSON and dates laid out; binary cells can be downloaded.</li>
  <li><strong>Double-click a value</strong> to change it where it is. <kbd>↵</kbd> or <kbd>Tab</kbd> keeps it, <kbd>Esc</kbd> leaves it as it was. Nothing is written yet: the changes wait, marked, until <em>Review and save</em> shows each one, before and after. They go in all together, or none.</li>
  <li><strong>Edit, duplicate, delete</strong>: the pencil of a row opens all of it in a form, also what the grid has no room for: long texts, files, sets. The form knows the type of each column: enums are lists, dates have a calendar, <code>NULL</code> is a choice and not an empty text. If somebody changed the row while you were editing it, Mario says so instead of writing over it.</li>
</ul>
<p>Rows are changed by editors and managers. A table needs a primary key, or a unique index that is never <code>NULL</code>, to tell its rows apart: without one, add it in <em>Structure</em> or use SQL. Views and mirrors are only read.</p>

<h2 id="import">CSV in, CSV out</h2>
<p><strong>Export</strong> downloads what the filters show, as CSV, JSON or SQL — or <strong>without personal data</strong>. The whole database is an <code>.sql.gz</code> file from the <em>Export</em> menu of the <em>Data</em> tab: it is written in the background, and waits for you in <em>Activity</em> for a day. <strong>Import CSV</strong> reads a file up to 64 MB whose first line names the columns: all the rows go in, or none. Rows whose key is there already stop the import, or are changed: you choose.</p>

<h2 id="structure">Structure</h2>
<?= shot('structure', 'The structure of the orders table: columns with type and default, indexes, foreign keys in both directions, triggers, and the SQL that creates it') ?>
<p>Managers create and change tables, columns, indexes and foreign keys, rename, empty and delete them. The page shows what points at the table, its triggers, and the SQL that creates it. <em>Analyze</em> refreshes what the server knows about the rows; <em>Optimize</em> gives back the room of deleted ones.</p>

<h2 id="diagram">Diagram</h2>
<?= shot('diagram', 'The diagram of the shop: customers, orders, order lines, products and payments, joined by their foreign keys') ?>
<p>Every table and the foreign keys between them, laid out by themselves. Move and zoom, show only the keys, open a table with a click, download it as SVG.</p>

<h2 id="sql">SQL</h2>
<?= shot('sql', 'The SQL console with a saved query, Sales by month, and its thirteen rows') ?>
<ul>
  <li>One statement or many, each with its own result, up to 1,000 rows and 30 seconds. <kbd>Ctrl</kbd> <kbd>↵</kbd> runs.</li>
  <li><strong>Explain</strong> draws the plan of a query and says in words where it reads too much.</li>
  <li><strong>Save</strong> keeps a query with a name, in your own list for that database.</li>
  <li>Viewers can only read. Everybody stays inside the database: <code>USE</code> and <code>other.table</code> are refused by MariaDB, not by us.</li>
</ul>
<p>What people change here, and the statements they run, are in the <a href="/docs/audit-log/">audit log</a>.</p>

<h2 id="masked">People who see invented data</h2>
<p>With the role <em>Viewer, anonymized data</em> somebody can browse and export the tables with every personal value <a href="/docs/anonymization/">replaced</a>. They never receive the real ones, and cannot search or sort by them.</p>
<?php },
];

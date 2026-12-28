<?php

return [
    'path' => '/docs/anonymization/',
    'title' => 'Anonymization',
    'description' => 'Replace personal data in copies, mirrors, exports and duplicates of a MariaDB database: proposals by column, invented values in seventy languages, the same value always becoming the same one, relations intact.',
    'lead' => 'Developers need the shape of production, not the people in it. Say once what each column becomes; every copy that leaves without personal data follows.',
    'og' => ['title' => 'Real shape, {invented people}', 'kicker' => 'Docs · Databases'],
    'body' => function () { ?>

<?= shot('anonymization', 'The Anonymization tab for customers: each column, what it becomes and an example — first name, last name, email, phone, city, date of birth') ?>

<h2 id="where">Where it is used</h2>
<p>The database itself never changes. The rules apply to:</p>
<ul>
  <li><a href="/docs/mirrors/">mirrors</a> and <a href="/docs/databases/#duplicate">duplicates</a> with <em>Replace personal data</em>;</li>
  <li><a href="/docs/backups/">copies</a>, <a href="/docs/transfers/#export">exports to other servers</a> and downloads made <em>without personal data</em>;</li>
  <li>everything seen by people with the role <a href="/docs/users/#roles">Viewer, anonymized data</a>.</li>
</ul>

<h2 id="rules">What a column becomes</h2>
<p>Mario reads names and types and <strong>proposes</strong>: <code>email</code> an email, <code>phone</code> a phone number, <code>password</code> nothing. You see an example beside each one, and change what you want.</p>
<?= table(['Choice', 'What it does'], [
    ['Keep as it is', 'For what says nothing about anybody: prices, states, dates of orders.'],
    ['Hide', '<code>NULL</code>, or empty where the column needs something.'],
    ['Same shape, new characters', '<code>AB-1290/x</code> becomes <code>QK-7734/m</code>: codes, plates, document numbers.'],
    ['An invented value', 'Names, addresses, phones, companies, emails on <code>example.*</code> domains, IPs, IBANs, card numbers, texts of about the same length…'],
    ['Only in a language', 'What a country has of its own: an Italian <em>codice fiscale</em>, a French NIR, a Brazilian CPF.'],
]) ?>
<p><strong>Names and addresses from</strong> sets the language of the invented values, for the whole database.</p>

<h2 id="same">The same value, the same invention</h2>
<p>Within a database, a value always becomes the same one: the customer called <em>Schroeder</em> in one table has the same invented name in another, and tomorrow’s mirror agrees with today’s. Columns joined by a foreign key follow each other, so relations hold and joins work. Unique columns stay unique.</p>
<p>The link between the real and the invented value depends on a secret of this server and cannot be worked out from the copy.</p>

<h2 id="json">JSON and free text</h2>
<p>In a JSON column every text is replaced and the structure stays. Free text — notes, messages — is where personal data hides: Mario proposes to replace it when the name of the column says so. <strong>Look through the list once</strong> when a database is new, and when it gets new tables: they get their proposals by themselves.</p>
<?= callout('<p>Anonymized here means that names, contacts and identifiers are gone. A person can still stand out by what is left — the only customer in a village, one very large order. For data that leaves your organisation, look at it with that in mind.</p>', 'warn') ?>
<?php },
];

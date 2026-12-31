<?php

/**
 * The clips of the site: short scenes played over the real screenshots of docs/img/shots/ (assets/site.js).
 *
 * A shot: img (the screenshot), cam [scale, focus x, focus y] (the camera: 1 shows the whole width, the focus is
 * a fraction of the picture that the stage centres on), cur [x, y] (where the cursor goes, fractions of the
 * picture, or null), click (the cursor clicks), cap (the caption), ms (how long it lasts).
 *
 * Coordinates come from the screenshots of demo/screenshots.mjs: when one is taken again and its layout moves,
 * check the clips that use it.
 */

return [
    'problems' => [
        'title' => 'Find the N+1',
        'sub' => 'What your applications really send',
        'shots' => [
            ['img' => 'problems', 'cam' => [1.25, .6, .2], 'cur' => [.87, .114], 'click' => true, 'cap' => 'Record every query of a database for a minute…', 'ms' => 2800],
            ['img' => 'recording', 'cam' => [1.35, .45, .27], 'cur' => [.34, .275], 'cap' => '…and see the requests behind them: 1,691 queries in 163 requests.', 'ms' => 3000],
            ['img' => 'recording', 'cam' => [1.45, .38, .72], 'cur' => [.2, .775], 'cap' => 'N+1: one list of orders, then its customers one by one, 25 times.', 'ms' => 3400],
            ['img' => 'recording', 'cam' => [1.6, .34, .62], 'cur' => [.3, .65], 'cap' => 'With the line to write in Laravel: Order::with(\'customer\').', 'ms' => 3000],
            ['img' => 'problems', 'cam' => [1.45, .36, .33], 'cur' => [.2, .306], 'cap' => 'SQL injection shows up too: a condition somebody added to a query.', 'ms' => 3400],
        ],
    ],
    'access' => [
        'title' => 'Who gets in, and from where',
        'sub' => 'Users with scopes, addresses by database',
        'shots' => [
            ['img' => 'access', 'cam' => [1.35, .36, .36], 'cur' => [.145, .33], 'cap' => 'Every database has a list of the addresses it accepts.', 'ms' => 2800],
            ['img' => 'access', 'cam' => [1.7, .3, .43], 'cur' => [.2, .43], 'cap' => 'One address or a network, with a note. Everybody else finds the port closed.', 'ms' => 3400],
            ['img' => 'access', 'cam' => [1.35, .5, .7], 'cur' => [.46, .71], 'cap' => 'And users with one scope per database: read, read and add, read and write, full.', 'ms' => 3400],
            ['img' => 'connect', 'cam' => [1.25, .6, .66], 'cur' => [.905, .635], 'click' => true, 'cap' => 'Copy the lines into the application: Laravel, PHP, Node.js, Python.', 'ms' => 3000],
        ],
    ],
    'data' => [
        'title' => 'Look inside',
        'sub' => 'Rows, structure, diagram, SQL',
        'shots' => [
            ['img' => 'rows', 'cam' => [1.2, .5, .4], 'cur' => [.35, .34], 'cap' => 'Browse any table: search, filter, sort, follow the keys.', 'ms' => 2800],
            ['img' => 'row', 'cam' => [1.3, .62, .4], 'cur' => [.93, .217], 'click' => true, 'cap' => 'Open a row, change it, see what points at it.', 'ms' => 2800],
            ['img' => 'diagram', 'cam' => [1.25, .5, .5], 'cur' => [.4, .62], 'cap' => 'The whole database as a diagram, drawn from its foreign keys.', 'ms' => 3000],
            ['img' => 'sql', 'cam' => [1.3, .6, .4], 'cur' => [.265, .42], 'click' => true, 'cap' => 'Or write SQL, with your saved queries at hand.', 'ms' => 3000],
        ],
    ],
    'backups' => [
        'title' => 'Copies that were tried',
        'sub' => 'On a schedule, elsewhere, restored to prove it',
        'shots' => [
            ['img' => 'backups', 'cam' => [1.35, .5, .27], 'cur' => [.576, .27], 'cap' => 'Copies on a schedule, here and on your S3 bucket or SFTP server.', 'ms' => 3000],
            ['img' => 'backups', 'cam' => [1.6, .6, .6], 'cur' => [.706, .556], 'cap' => 'Each one was restored into an empty database and counted: that is what the green says.', 'ms' => 3600],
            ['img' => 'backup-schedule', 'cam' => [1.35, .4, .5], 'cur' => [.15, .5], 'cap' => 'Every six hours for three days, every night for a month, every Sunday for a year.', 'ms' => 3400],
            ['img' => 'mirror', 'cam' => [1.4, .4, .3], 'cur' => [.24, .355], 'cap' => 'A mirror: a read-only copy that refreshes itself, and freezes if its source loses its rows.', 'ms' => 3800],
        ],
    ],
    'anonymization' => [
        'title' => 'Real shape, invented people',
        'sub' => 'Copies without personal data',
        'shots' => [
            ['img' => 'anonymization', 'cam' => [1.3, .6, .4], 'cur' => [.53, .35], 'cap' => 'Mario proposes what each column becomes: names, emails, phone numbers…', 'ms' => 3200],
            ['img' => 'anonymization', 'cam' => [1.55, .68, .55], 'cur' => [.8, .55], 'cap' => '…in the language you choose. The same value always becomes the same one.', 'ms' => 3400],
            ['img' => 'anonymization', 'cam' => [1.55, .62, .66], 'cur' => [.56, .67], 'cap' => 'Keys follow each other, so relations still hold.', 'ms' => 2800],
            ['img' => 'mirror', 'cam' => [1.4, .4, .28], 'cur' => [.207, .26], 'cap' => 'Developers get a database that is refreshed every night, with nobody in it.', 'ms' => 3400],
        ],
    ],
    'server' => [
        'title' => 'A server that keeps itself',
        'sub' => 'Tuned, updated, watched',
        'shots' => [
            ['img' => 'performance', 'cam' => [1.25, .5, .2], 'cur' => [.28, .186], 'cap' => 'MariaDB is set for this server: its memory, its processors, its disk.', 'ms' => 3200],
            ['img' => 'performance', 'cam' => [1.4, .5, .4], 'cur' => [.494, .419], 'cap' => 'The swap grows when memory runs short, and shrinks afterwards.', 'ms' => 3200],
            ['img' => 'updates', 'cam' => [1.35, .62, .55], 'cur' => [.74, .546], 'click' => true, 'cap' => 'Mario, MariaDB and Ubuntu update at night — or now.', 'ms' => 3000],
            ['img' => 'monitor', 'cam' => [1.15, .5, .7], 'cur' => null, 'cap' => 'And a month of charts says how it is doing.', 'ms' => 3000],
        ],
    ],
];

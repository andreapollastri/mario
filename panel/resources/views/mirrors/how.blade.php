@include('partials.how', ['title' => 'How a mirror works', 'steps' => [
    'Copy the source' => 'At each refresh Mario copies the whole source: a database of this server, or of another one. Personal data is replaced now, if you asked for it.',
    'Check for losses' => 'If the source lost '.(int) config('mario.mirrors.freeze_percent', 25).'% or more of its tables or rows since the last time, the mirror freezes: it keeps what it has, and asks you.',
    'Prepare it beside' => 'The new version is loaded in a temporary database. Whoever reads the mirror goes on reading the old one.',
    'Switch' => 'All the tables are exchanged in one instant. Nobody ever sees half a copy.',
    'Keep the old ones' => 'Every version stays in the history for as long as its frequency says, and can be restored in another database.',
], 'note' => 'Nobody can write to a mirror, not even its managers. To work on the data, restore a version into a new database, or duplicate the mirror.'])

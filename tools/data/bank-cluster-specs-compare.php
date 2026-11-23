<?php

declare(strict_types=1);

/** The cross-cluster comparison article. It is its own cluster so it links every hub. */

return [

'bank-drops-bank-logs-and-bank-takeover-compared' => [
    'cluster' => 'compare',
    'kw' => 'bank drops vs bank logs',
    'meta' => 'Bank drops vs bank logs vs takeover is really a choice between an account, a login and a live session. Here is what each one actually changes on the day.',
    'topics' => ['bank drops', 'bank takeover', 'business banking', 'statements'],
    'tags' => ['bank drops', 'bank takeover', 'business banking', 'statements'],
    'body' => "Three words that get used interchangeably by people selling. What actually differs between them if you have to pick one to start with?",
    'answers' => [
        ['t' => "The three are different layers, and bank drops vs bank logs is the wrong comparison to start from. A drop is an account. A log is a login to somebody else's account. A takeover is a session inside that account.\nPick by which layer you are missing, not by which sounds strongest. If you have no receiving account, a log is useless however good it is.",
         'r' => ["Layers, not alternatives. Best framing."]],
        ['t' => "Cost runs the other way. A drop is the cheapest and a takeover is the dearest, and the price rises with the layer because the layer above reduces work.",
         'r' => ["Price tracks convenience, yes."]],
        ['t' => "Disagree that they are layers. In practice a log and a drop are bought together as one plan, and treating them as separate purchases is how people end up with a log and nowhere to send the money.",
         'r' => ["Buy the pair, not the piece."]],
        ['t' => "The failure mode is different for each. A drop fails by freezing, a log fails by locking the login, a takeover fails when the owner picks up their phone.",
         'r' => ["Each has its own way to die."]],
        ['t' => "Drop is the layer to own. A drop you opened yourself survives every other change, and a rented one at least stays in your control.",
         'r' => ["Own the layer you can keep."]],
        ['t' => "Business banking and statements sit underneath all three. A business account changes the paperwork, and a statement is often what a bank asks for when it queries the activity.",
         'r' => ["Paperwork is the substrate."]],
        ['t' => "Last time I checked, the cheapest working setup was a log plus a rented drop for around $200 all in, and the same run with a takeover instead cost closer to $500.",
         'r' => ["That spread is about right."]],
        ['t' => "If you are learning, start with the drop. It is the layer with the fewest moving parts and the one that teaches the most about timing.",
         'r' => ["Learn on the drop, yes."]],
        ['t' => "Whichever you start with, plan the exit before the entry. Every one of these three ends when somebody notices.",
         'r' => ["Exit first, always."]],
        ['t' => "Bank drops vs bank logs, and where the takeover fits.\nA drop is the only layer you can own outright. You open it, you keep the login, and nothing about it expires while you sleep. That permanence is why the drop should be the first thing you buy, and the last thing you throw away.\nA log is a rental of somebody's login. It comes with a session, a number and a timer, and the timer is the owner's attention. Everything you plan has to fit inside that attention span, which for most accounts is a day or two.\nA takeover is the same rental with the difficult part already solved. You pay three or four times the price of a log to skip a device prompt and a code, and you accept the same clock in exchange.\nUnderneath all three sits the paperwork. A business account with an entity behind it changes what a bank rests on, and a statement is what gets produced when a bank queries the activity. Neither is glamorous and both decide whether a run is smooth or a fortnight of letters.\nThe order that works, own a drop, rent a log when you need reach, and only pay for a takeover when the timeline is genuinely tight.",
         'r' => ["Own the drop, rent the rest. Good summary.", "The permanence point is the one people miss."]],
        ['t' => "They are layers of the same run, not three different games.",
         'r' => ["Correct."]],
    ],
],

];

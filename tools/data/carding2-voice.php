<?php

declare(strict_types=1);

/**
 * Voice overlay for the carding2 batch (Series 13): non vbv, bins, fullz and clone cards.
 *
 * Merged on top of tools/data/carding-voice.php by tools/generate-carding2-discussions.php, so
 * every carding-voice angle stays available and these keys are added next to them. Slots match
 * the general voice plus {P}, {T}, {X}, {Y}, {SHOP}, {ALT}, {AMT}, {DAYS}, {PRICE}.
 *
 * The scamz/vendorz pools carry the "somebody got burned on telegram" register, so a share of
 * the threads reads like members comparing notes about sellers rather than explaining mechanism.
 *
 * Keep lines free of pipes and of the em dash, both are reserved by the importer.
 */

return [
    'angles' => [
        'nonvbvy' => [
            'Non vbv is a property of {X} on a given run, not a badge on {P}. It changes with the checkout.',
            'Frictionless is chosen by {X}, so build the impression the issuer already trusts.',
            'Somebody will say non vbv means no verification. It means the issuer skipped the forced challenge, nothing more.',
            'The exemption was decided before you saw the page. {X} was already scored.',
            'Amount and merchant together decide it. {X} under the exemption threshold is what keeps it quiet.',
            'A card that challenges small and passes big usually means {X} is doing the work, not the bin.',
            'Never grade {P} off one frictionless run. {X} has to repeat on a second merchant before it counts.',
            'The honest answer on {T} is that {X} is issuer policy, and policy moves.',
        ],
        'binz' => [
            'A bin is {X} and a type. Everything past that is inference.',
            'Reading a bin properly means {X} first, limit talk last.',
            'Ranges go stale because issuer policy moves. Recheck {X} monthly rather than trust an old sheet.',
            'A bin list is a starting point. {X} tells you whether any of it was worth keeping.',
            'Debit and credit ranges read differently at authorisation. {X} is where you see the split.',
            'A bin check is one data point on one day. {X} without a date is a rumour.',
            'Prepaid caps out for account reasons, not bin reasons. {X} is the difference.',
            'The useful part of {T} is {X}, and it costs nothing to note it properly.',
        ],
        'fullzq' => [
            'Fullz grading is {X} first and price last. Cheap records cost more per working one.',
            'A fullz is only as good as its {X}. A missing or stale field makes the whole record useless.',
            'Age matters less than {X} agreeing with itself. A newer record that matches beats an old one that does not.',
            'Read {P} like an underwriter. {X} gaps are exactly what the bank sees first.',
            'Never trust a seller summary. Pull {X} and confirm before you open anything.',
            'Buy a small batch, grade it, then buy the rest. {X} tells you which seller is honest.',
            'The DOB and the {X} have to line up or the record is cosmetic.',
            'A fullz is an identity, not a card. {X} is what makes it usable past a checkout.',
        ],
        'clonez' => [
            'Clone work is {X} and patience. The hardware is the easy part.',
            'A clone is only as good as the {X} behind it, and that is decided before you write anything.',
            'Track data, service code, {X}. Get {X} wrong and the plastic is scenery.',
            'Test on something cheap before you trust {P} at a counter.',
            'Magstripe is forgiving and noisy. Chip work is quieter and slower. {X} is where people get caught.',
            'Writing properly means {X} once, not re-writing the same card until it sticks.',
            'The clone and the original share {X}, so behaviour on both is the tell.',
            'Keep one clean baseline setup and {X} will stay reproducible.',
        ],
        'checkz' => [
            'Check {X} on a tolerant merchant before you care about the result.',
            'Two merchants, two amounts, two dates. That is the minimum bar for calling {P} tested.',
            'Free checkers are a first filter, never a verdict. The issuer decides {X}.',
            'Write results down with the date. An undated {X} is a rumour you will misquote.',
            'Verify {X} yourself even with a source you rate, because sellers grade on different things.',
            'The cheapest wasted money is {X} checked badly.',
            'One live test beats ten free checks, and {X} tells you which to run.',
            'Match {X} to the merchant before you spend, not after.',
        ],
        'vendorz' => [
            'Pick a vendor on {X}, not on a vouch thread. Vouches are the easiest thing to fake.',
            'A real vendor answers a specific question about {X} before you pay.',
            'Escrow exists because {X} is the whole risk. Use it for anything you cannot afford to lose.',
            'Buy small from a new source. {X} over one batch tells you more than a month of reading.',
            'The good sellers date {X}. The ones who do not are selling you yesterday.',
            'If a vendor cannot explain {X}, they are reselling someone else’s sheet.',
            'Trust is built on repeated {X}, not on the first smooth order.',
            'Ask what happens after a bad batch before you pay. {X} reveals the real vendor.',
        ],
        'scamz' => [
            'Nine times out of ten the problem is {X}, not the card. Sellers blame the buyer first.',
            'The classic exit is the deposit. Once {X} is paid the reply time triples.',
            'A screenshot is not proof of {X}. Sell the story, not the picture.',
            'The recycled list is the oldest trick on telegram. Same {X}, new date, new price.',
            'If the vouch thread only ever posts wins, {X} is the thing nobody is checking.',
            'Shillers write the review before the order lands. {X} tells you which side they are on.',
            'The refund promise is the hook. Ask about {X} after a bad batch, not before paying.',
            'Middlemen add a fee and remove accountability. {X} is what you lose in the middle.',
        ],
        'cashz' => [
            'The exit is where people get lazy. {X} is studied far less than the entry and costs more.',
            'Spread the cashout across two routes and neither looks like the other. {X} is the tell.',
            'Fast and quiet rarely coexist. Pick based on {X} and accept the other end.',
            'Every rail leaks somewhere. {X} is the leak, so price it in before you commit.',
            'Keep the first cashout small so {X} teaches rather than stings.',
            'Cashout is a fee argument, not a hobby. {X} decides how much survives.',
            'Log {X} on every exit and the good routes will show themselves.',
            'Do not mix a cashout run with a learning run. {X} will blur both.',
        ],
        // ANGLES_END
    ],
    'support' => [
        'Worth adding that {X} is what makes this repeatable rather than lucky.',
        'The people who do well here keep notes a stranger could follow.',
        'Everything reads better with a date and an amount attached.',
        'If you cannot explain why it worked, you cannot make it work twice.',
        'Small money, real merchant, written notes. That combination teaches fastest.',
        'Assume the merchant changed something last week, because they usually did.',
        'Cost per working result is the only number worth optimising, not headline price.',
        'The margin lives in the boring parts, never in the clever ones.',
        'Most failed posts about {T} are missing the {X} step entirely.',
        'If the plan needs four things to go right, simplify it to two.',
        'Grade before you commit, even with a source you trust.',
        'Learn {X} on something disposable rather than the good batch.',
    ],

    'tip' => [
        'Practical tip, note {X} before you change anything else.',
        'Keep the amount low enough that a failure is tuition rather than a loss.',
        'Set the drop up before the order, never after.',
        'Price the exit before you price the entry.',
        'Run the chain once on throwaway money before you scale anything.',
        'Keep a second source for {X} so one bad vendor does not stop you.',
        'Read the terms page, it is dull and it is where the surprises live.',
        'Batch your notes weekly, memory lies after a few days.',
        'Ask the vendor one specific question about {X} before paying.',
        'Keep a spare of anything that fails quietly. Swap before you blame the method.',
    ],

    'caveat' => [
        'One caution, {X} changes and stale notes cost real money.',
        'Careful with general advice, {X} varies by issuer and country.',
        'Do not overfit to one good run. {X} resets eventually.',
        'Beware sellers who cannot answer a specific question about {X}.',
        'Do not trust a vouch thread alone, check {X} yourself.',
        'Careful with bulk before you have graded {X} properly.',
        'If {X} looks perfect and it still fails, the problem is elsewhere.',
        'The riskiest moment is right after a good run. {X} is why.',
    ],

    'replies' => [
        'scamz' => [
            'Same story here. {X} was the giveaway and I ignored it.',
            'The telegram pattern never changes, deposit first, {X} second, silence after.',
            'Had this exact thing with a vendor. {X} is what I would check next time.',
            'Shillers everywhere on telegram, {X} in a DM tells you nothing.',
            'This is why I only buy small first now. {X} over one batch is the test.',
            'Blocked me too. {X} disappeared with the rest of the conversation.',
            'The duplicate list scam is real, {X} was identical down to the spacing.',
            'Vouches are bought, {X} is the only thing worth reading.',
            'Escrow solved this for me. {X} never became a problem again.',
            'Genuine question, did {X} reply to anyone after the deposit?',
        ],
        'vouchz' => [
            'Vouch for the approach, {X} matched what I got.',
            'Can vouch, ran this for {DAYS} and {X} held.',
            'Buying small first worked for me too, {X} is the right test.',
            'Reliable enough that I stopped shopping around. {X} is why.',
            'Yeah this vendor answered a real question about {X} before I paid. Rare.',
            'Copped twice from the same source, {X} was consistent both times.',
        ],
        'disputez' => [
            'Did you ask about {X} before paying, or after?',
            'What was the batch size, because {X} behaves differently at volume.',
            'Was {X} identical to a list you already had? That is the tell.',
            'How long did you wait before flagging it? {X} usually goes quiet in {DAYS}.',
            'Did the seller offer replacements or just an excuse about {X}?',
            'Screenshot the whole {X} conversation, not just the wins.',
        ],
    ],
    // TAIL_END
];

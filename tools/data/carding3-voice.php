<?php

declare(strict_types=1);

/**
 * Voice overlay for the carding3 batch (Series 14): fullz and binz.
 *
 * Merged on top of tools/data/carding-voice.php and tools/data/carding2-voice.php by
 * tools/generate-carding3-discussions.php, so every earlier angle stays available and these keys
 * are added next to them. Slots match the general voice plus {P}, {T}, {X}, {Y}, {SHOP}, {ALT},
 * {AMT}, {DAYS}, {PRICE}, {CTRY}.
 *
 * The fullzq3 / binz3 pools are deep, so 400 threads do not start repeating themselves. The
 * scamz3 / vouchz3 / disputez3 replies carry the "somebody got burned on telegram" register, so a
 * slice of the batch reads like members comparing notes about a seller rather than explaining a
 * mechanism.
 *
 * Keep lines free of pipes and of the em dash, both are reserved by the importer.
 */

return [
    'angles' => [
        'fullzq3' => [
            'A fullz is {X} plus a credit file, and the file is the part most people never read.',
            'Grade {X} before you grade the seller. {X} is the only thing you can check yourself.',
            'Fresh means {X} moved recently, not that the row was pasted into a list this morning.',
            'The underwriter reads {X} first, so read it the same way before you commit.',
            'A mismatched {X} fails quietly at checkout and loudly at the bank.',
            'Two fields decide whether {P} is usable, and {X} is one of them.',
            'Cheap fullz are cheap because {X} is thin, recycled or plainly wrong.',
            'Age alone says nothing. A two month old record with clean {X} beats a fresh one with gaps.',
            'Pull {X} yourself and compare. If it does not match the listing, the seller wrote the listing.',
            'This is the step people skip. {X} is boring to check and it is where the money is lost.',
        ],
        'binz3' => [
            'A bin is {X} and a product type. The limit talk comes later and mostly guesses.',
            'Read {X} before you read the level, because a platinum on a thin issuer is still thin.',
            'Two cards on one bin behave differently because {X} is per account, not per prefix.',
            'Checkers give you {X} and nothing about behaviour. Behaviour needs a live test.',
            'A bin sheet without a date on {X} is a story, not data.',
            'Debit and credit split at the funding source, and {X} is where that shows.',
            'Ranges get reused by the networks, so an old {X} can be a live range under a new issuer.',
            'The prefix tells you {X}. Everything you infer past that needs verifying.',
            'Prepaid caps out on programme rules, not on the bin, and {X} is the difference.',
            'Note {X} with the merchant and the amount, otherwise the note is useless in a week.',
        ],
        'scamz3' => [
            'Nine times out of ten it is {X}, not the card. Sellers always blame the buyer first.',
            'The deposit is the classic exit. Once {X} is paid the replies slow to a crawl.',
            'A screenshot proves nothing about {X}. It proves somebody can type.',
            'The recycled sheet is the oldest telegram trick. Same {X}, new date, new price.',
            'If the vouch channel only ever posts wins, {X} is the field nobody is checking.',
            'Shillers write the review before the order lands. {X} tells you which side they are on.',
            'The refund promise is the hook. Ask what happens to {X} after a bad batch.',
            'Middlemen add a fee and remove accountability. {X} is what gets lost in the middle.',
            'The trick is a partial delivery. The first {X} works, the rest is filler.',
            'Nobody ever gets the original {X} they were shown in the sales post.',
        ],
    ],
    'support' => [
        'Worth adding that {X} is what makes it repeatable rather than lucky.',
        'The people who do well here keep notes a stranger could follow.',
        'Everything reads better with a date and an amount attached.',
        'If you cannot explain why it worked, you cannot make it work twice.',
        'Small money, real merchant, written notes. That combination teaches fastest.',
        'Assume the issuer changed {X} last week, because they usually did.',
        'Cost per working result is the only number worth optimising, not headline price.',
        'Most failed runs about {T} are missing the {X} step entirely.',
    ],

    'tip' => [
        'Practical tip, write down {X} before you change anything else.',
        'Keep the amount low enough that a failure is tuition rather than a loss.',
        'Recheck {X} monthly rather than trusting a sheet you saved in spring.',
        'Run the chain once on throwaway money before you scale anything.',
        'Keep a second source for {X} so one bad vendor cannot stop you.',
        'Batch your notes weekly, memory lies after a few days.',
        'Ask the vendor one specific question about {X} before paying anything.',
        'Match {X} to the merchant before you spend, not after the decline.',
    ],

    'caveat' => [
        'One caution, {X} shifts and stale notes cost real money.',
        'Careful with general advice, {X} varies by issuer and by country.',
        'Do not overfit to one good run. {X} resets eventually.',
        'Beware a seller who cannot answer a specific question about {X}.',
        'Do not trust a vouch thread alone, check {X} yourself.',
        'Careful with bulk before you have graded {X} properly.',
        'If {X} looks perfect and it still fails, the problem is elsewhere.',
        'The riskiest moment is right after a good run. {X} is why.',
    ],

    'replies' => [
        'scamz3' => [
            'Same here. {X} was the giveaway and I ignored it.',
            'The telegram pattern never changes, deposit first, {X} second, silence after.',
            'Had this exact thing with a seller. {X} is what I check first now.',
            'Shillers everywhere in those channels, {X} in a DM tells you nothing.',
            'This is why I only buy small first now. {X} over one batch is the test.',
            'Blocked me too. {X} went with the rest of the chat.',
            'The duplicate sheet scam is real, {X} was identical down to the spacing.',
            'Vouches are bought. {X} is the only line worth reading.',
            'Escrow solved this for me and {X} stopped being a problem.',
            'Genuine question, did {X} ever reply to anyone after the deposit?',
        ],
        'vouchz3' => [
            'Vouch for the approach, {X} matched what I got.',
            'Can vouch, ran this for {DAYS} and {X} held.',
            'Buying small first worked for me too. {X} is the right test.',
            'Reliable enough that I stopped shopping around, {X} is why.',
            'The seller answered a real question about {X} before I paid. Rare.',
            'Bought twice from the same source, {X} was consistent both times.',
            'Grade first and {X} sorts the honest sellers from the rest on its own.',
            'Slow and steady on this one, {X} is not a race.',
        ],
        'disputez3' => [
            'Did you ask about {X} before paying, or after?',
            'What was the batch size, because {X} behaves differently at volume.',
            'Was {X} identical to a sheet you already had? That is the tell.',
            'How long did you wait before flagging it? {X} usually goes quiet inside {DAYS}.',
            'Did the seller offer replacements or just an excuse about {X}?',
            'Screenshot the whole {X} conversation, not just the wins.',
            'Ask for {X} dated and the excuse usually falls apart.',
            'Push for a partial refund on {X} rather than a full redo.',
        ],
    ],
];


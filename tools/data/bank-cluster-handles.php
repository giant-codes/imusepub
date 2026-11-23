<?php

declare(strict_types=1);

/**
 * Author handles for the bank-cluster unit files, split by the era the account joined.
 *
 * Every handle is a real row in `users` (country taken from user_profile_details), so a
 * handle used in a unit file links to an existing account and renders with that account's
 * join date, country flag and avatar. `old` joined before 2018; `new` joined between
 * 2026-11-06 and 2026-11-12, the window the brief pins for new accounts.
 *
 * Countries are spread across US, GB, CA, NG, IN, PH, BR, DE, UA, VN, ID, GH, RO, PL.
 */

return [
    'old' => [
        // BR
        'proxyking', 'warmprofile', 'dunlin', 'elder_gate', 'binwalker621', 'hardpro', 'blockmaster', 'daemontrader',
        'vectordealer', 'maddealer', 'threadline', 'zeroninja', 'amberking', 'stackmaster', 'nulluser', 'chiseljr78',
        'straitdiver513',
        // CA
        'verdigris', 'driftwood_j', 'staticline', 'silverwolf', 'crimsonwolf', 'primeline', 'luckyporter', 'wiredcourier', 'whirl28',
        // DE
        'bincollector', 'twite_bird', 'threadbanker995', 'busypilot', 'lunarbyte', 'orbitline690', 'luckyninja',
        'shadowrider', 'northbroker',
        // GB
        'pioneer', 'loglarry', 'gudgeon', 'umbra_lane', 'siskin', 'redshank', 'cob_light', 'solarboss', 'driftcode29',
        'pixellord842', 'urbanpilot', 'boldman454', 'blindman', 'sharpbyte', 'fastkeeper', 'springcooper_eth',
        'sickle729', 'sigil87',
        // GH
        'capetowncc', 'wireworm', 'aldercarr', 'pennywort', 'mizzen', 'bollard_9', 'binkeeper', 'orbitninja',
        'quantumraven', 'nulljr', 'echoboss816', 'deeptrader', 'sablepro259', 'daemonline', 'signalpro',
        'scalpstore_dex', 'brookx17',
        // ID
        'dubaidrops', 'slack_water', 'spall', 'staithe', 'bastion', 'kelpbed', 'bramble_net', 'oystercatcher',
        'madpilot', 'southdealer', 'dropkid', 'emvbull', 'fuzzyfox', 'wiseporter', 'shellwolf', 'bolddealer792',
        // IN
        'socksresidential', 'chalkface', 'raddle', 'lantern_fish', 'quantumporter', 'wildpro', 'hardwalker',
        'fuzzyninja957', 'cardfox', 'sabletrader', 'echobanker', 'zeroline962', 'vectorporter', 'redacted', 'clutch19',
        // NG
        'lagoslogs', 'fingertip', 'low_orbit', 'sundial_ghost', 'yellowhammer', 'turnstone', 'plovergrey', 'wick_light',
        'cipherkeeper', 'silverkey', 'threadmaster', 'stackman', 'packetshark', 'cachex', 'nulltrader', 'ghostking',
        'tokenagent', 'neofox', 'coinline_btc', 'fernreader688', 'nullfile112',
        // PH
        'rowan_tide', 'hollis_marrow', 'dulcet_null', 'tealwing', 'hartstongue', 'wiredbull728', 'wildbyte',
        'threaddealer', 'vinylowl876', 'quantumline', 'opticline', 'opticshark', 'sickleio8', 'pineio40',
        // PL
        'hogback', 'ghosthawk', 'wildbear355', 'atlasrider', 'orbitkeeper', 'shellmaster', 'ghostmaster', 'deltaman621', 'atlasdev',
        // RO
        'bloomery', 'flintlock', 'fish_quay', 'sablebull', 'silentdev', 'blockdev', 'swiftbyte204', 'magstripe',
        'silentcode186', 'blackbox', 'sharptrader', 'signalbroker', 'hardledger_btc',
        // UA
        'chalkline', 'sparrow_hawk', 'wheatear', 'godwit', 'hoarfrost', 'kelp_strand', 'kernelrider', 'sharpbear',
        'echobroker', 'packetkid27', 'shellrider', 'wiredlord', 'vectorcode', 'ghostz', 'bouldermajor', 'swing79',
        // US
        'nullbyte', 'plasticpete', 'dumpdiva', 'sunken_bell', 'gilded_thimble', 'halftone', 'fieldfare', 'cormorant_9',
        'packetfox337', 'optickid', 'cryptocourier', 'cipherwalker379', 'shellwalker32', 'sharpkid', 'coldbanker',
        'swiftpro', 'driftdev392', 'ghost', 'screw_bagholder', 'ash_stool',
        // VN
        'istanbuliin', 'bellows', 'halcyon_drift', 'coal_scuttle', 'bogbean', 'whinchat', 'kernelcourier', 'rootrider',
        'driftporter', 'wildline', 'coldshark', 'cobaltkid699', 'ghostrider818', 'pivotgaff327', 'tidepoolpost',
    ],
    'new' => [
        // BR
        'quartzprobe', 'zephyrvault', 'basaltpath', 'nimbusflux', 'petrelcore', 'opalpeak', 'hazelstone', 'opalknot',
        'quayspool', 'verdantpeak', 'reefbrook', 'frostscale', 'swiftx', 'cobaltraven', 'birchvault', 'sockline185',
        'nightjr808', 'vectorbanker', 'yonderpeak', 'daemonjr', 'driftpro910', 'daemonking',
        // CA
        'aetherstone', 'emberprobe', 'wisptrace', 'mapleprobe', 'cinderfield', 'basaltflux', 'eclipsestone',
        'eclipsespool', 'echocode70', 'socketagent70', 'pixeltwo', 'northpilot', 'emvkid270', 'wildfox696', 'emvz580', 'freshpro519',
        // DE
        'willowcrest', 'lagoonanvil', 'quillhood', 'juniperbyte', 'fastkeeper622', 'hardking', 'luckyshark120',
        'wificheck', 'matrixwolf619', 'ghostz647', 'vectorkeeper', 'boldx62', 'glitchtwo52', 'ledgerlord88', 'darkdev19',
        'binaryninja83', 'fuzzykid296', 'crimsonboss473', 'northdealer262',
        // GB
        'jaspercrest', 'lumenloop', 'fjordport', 'opalmesh', 'reeffield', 'emberflux', 'lyrashard', 'novafield',
        'zetaknot', 'hazelflux', 'busykid', 'glacierpath', 'vegashard', 'kelpanvil', 'quantumz48', 'ledgerking297',
        'staticjr795', 'deltatrader', 'maplecrest', 'silverjr16', 'wildx', 'primeking723', 'binkid', 'thistletrail',
        'cryptohawk831',
        // GH
        'galevault', 'jasperscale', 'quaypeak', 'frostforge', 'lyrastone', 'indigofield', 'hazelcore', 'harborstone',
        'talonpeak', 'fjordbrook', 'blockowl', 'maplehood', 'nimbusbrook', 'freshbear', 'neotrader', 'petrelrelay',
        'xenoncore', 'basaltpeak', 'birchpath', 'embermesh', 'hardcode', 'darkowl670', 'lunarops387', 'idleline407', 'ironboss',
        // ID
        'mapleloop', 'xenonstone', 'cinderwire', 'vegaknot', 'willowmesh', 'verdanthood', 'mossforge', 'jasperanvil',
        'emberstone', 'binowl', 'ghostbear637', 'pyxpath', 'stackdealer', 'solarbull', 'socketdealer', 'deepbyte',
        'shelllord', 'talonscale', 'summitcrest', 'hardwolf', 'fasthunter471', 'kernelking761', 'wiredkeeper135',
        'shellninja348', 'quantumbroker',
        // IN
        'cindermesh', 'junipercore', 'indigoknot', 'emberridge', 'frostledge', 'hazelscale', 'cedarwire', 'frostrelay',
        'junipervault', 'droptrader308', 'onyxbanker', 'eclipsepeak', 'cardz', 'southcourier', 'fuzzyx', 'blindbull',
        'thistleport', 'wiredraven', 'stackdev', 'pyxspool', 'wildjr', 'wiredx', 'bytewalker', 'jasperfield', 'madninja982',
        // NG
        'cinderbyte', 'aethercore', 'zetastone', 'birchport', 'birchscale', 'pyxvault', 'orionpath', 'willowport',
        'quaystone', 'packetshark325', 'idlekid', 'ledgerpilot163', 'blockpro', 'juniperridge', 'onyxhunter437',
        'reefstone', 'lagoonmesh', 'nodebear986', 'kelprelay', 'novamesh', 'copperbroker', 'amberboss', 'nimbusbyte',
        // PH
        'quartzridge', 'petrelhood', 'indigoflux', 'lagoondrift', 'lumentrace', 'eclipsebrook', 'maplestone',
        'harbormesh', 'emberhood', 'orbitz48', 'orionspool', 'proxyx276', 'madbanker', 'staticshark', 'bufferbear481',
        'nodex', 'signalman140', 'saltround', 'swiftwolf', 'juniperfield', 'sharptrader281', 'lyrapeak', 'harborflux',
        'aetherport', 'fuzzykeeper833',
        // PL
        'zirconhood', 'kelpforge', 'nimbusfield', 'wisploop', 'lyraprobe', 'umbragate', 'wispwire', 'lunarrider',
        'glaciergrid', 'pixelpilot912', 'quayforge', 'lagoonforge', 'nimbusgrid', 'binarykid', 'onyxx', 'primemaster638', 'nullpro82',
        // RO
        'juniperanvil', 'zetaridge', 'frostpeak', 'verdantrelay', 'vegafield', 'cedarmesh', 'zetabrook', 'xenonhood',
        'lumenhood', 'nimbusrelay', 'mossdrift', 'yondertrail', 'onyxcourier', 'shadowpilot', 'kelphood', 'kelpscale',
        'nimbuscore', 'southrider', 'sharpdev', 'harborwire', 'aetherscale', 'thistlehood', 'clovergrid', 'stackowl', 'cobaltlord549',
        // UA
        'verdantcore', 'maplespool', 'irisdrift', 'frostwire', 'summitrelay', 'fjordloop', 'cedarbyte', 'yarrowport',
        'petrelmesh', 'willowscale', 'verdanttrace', 'ledgerx701', 'nimbusgate', 'thistlegate', 'kernelpro', 'nimbusanvil',
        'harborpeak', 'basaltstone', 'mossscale', 'kelpknot', 'southpilot', 'aetherprobe', 'swiftbroker940',
        'tokenlord611', 'freshninja840',
        // US
        'yarrowanvil', 'yonderpath', 'flintridge', 'kelpdrift', 'flintvault', 'cloverspool', 'sierrapath', 'irisanvil',
        'indigoloop', 'ledgerhawk', 'quartzforge', 'rootdealer938', 'cleanrider', 'lumenmesh', 'cryptomaster',
        'coldboot', 'carddev706', 'thistlecrest', 'hazelloop', 'wiredpilot498', 'cardninja', 'irisknot', 'mosscrest', 'bytedealer',
        // VN
        'quillpath', 'vegatrace', 'cedarshard', 'opaltrail', 'lumenscale', 'mapleridge', 'thistlecore', 'galespool',
        'threadmaster182', 'pixelfox', 'driftops605', 'irishood', 'lagoongate', 'basaltvault', 'lyradrift', 'silentkeeper',
        'yonderhood', 'hashbear303', 'lagoonpath', 'eclipseridge', 'wiredops', 'blindpilot808', 'nullline',
    ],
];

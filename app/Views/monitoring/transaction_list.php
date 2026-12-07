<?= view('staffs/_layout_top', ['pageTitle' => $pageTitle, 'activeTab' => '']) ?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>

<?php
$in   = 'w-full border border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white rounded-lg px-3 py-2 text-sm focus:ring-primary focus:border-primary';
$btn  = 'px-4 py-2 rounded-lg bg-primary hover:bg-blue-600 text-white text-sm font-semibold';
$card = 'bg-white dark:bg-gray-900 rounded-xl border border-gray-200 dark:border-gray-800 shadow-sm';
// [label, stat key, quick filter, icon, colour]
$tiles = [
    ['Visitors Today', 'visitor', "{ type: 'VISITOR', today: true }", 'badge', 'blue'],
    ['Staff Today', 'staff', "{ type: 'STAFF', today: true }", 'groups', 'indigo'],
    ['Vendors Today', 'vendor', "{ type: 'VENDORPASS', today: true }", 'local_shipping', 'cyan'],
    ['TWP Today', 'twp', "{ type: 'TWP', today: true }", 'engineering', 'teal'],
    ['Denied Entry', 'denied', "{ tab: 'reject', today: true }", 'block', 'red'],
    ['Out Of Window', 'out_of_window', "{ oow: '1' }", 'schedule', 'amber'],
];
// Transaction List columns a user can tick on / off (No, View and Name always show)
$txCols = ['driver_type' => 'Type', 'pass_type' => 'Type Of Vendor', 'vehicle_type' => 'Type Of Vehicle', 'time_in' => 'Time In', 'time_out' => 'Time Out', 'ic' => 'IC/Passport No', 'location' => 'Location', 'in_lane' => 'In Lane No', 'out_lane' => 'Out Lane No', 'card_no' => 'Card ID', 'plate' => 'Plate No', 'mode_in' => 'Mode For In', 'mode_out' => 'Mode For Out', 'manual_reason' => 'Manual Reason', 'status' => 'Status'];
$inside = [
    ['Visitors', 'in_visitor', "{ type: 'VISITOR', status: 'Gate In' }"],
    ['Staff', 'in_staff', "{ type: 'STAFF', status: 'Gate In' }"],
    ['Vendors', 'in_vendor', "{ type: 'VENDORPASS', status: 'Gate In' }"],
];
$tone = [
    // [number colour, gradient for icon / accent]
    'blue' => ['text-blue-600', 'bg-gradient-to-br from-blue-500 to-blue-700'], 'indigo' => ['text-indigo-600', 'bg-gradient-to-br from-indigo-500 to-violet-600'],
    'cyan' => ['text-cyan-600', 'bg-gradient-to-br from-cyan-400 to-sky-600'], 'teal' => ['text-teal-600', 'bg-gradient-to-br from-emerald-400 to-teal-600'],
    'red' => ['text-red-600', 'bg-gradient-to-br from-rose-500 to-red-600'], 'amber' => ['text-amber-600', 'bg-gradient-to-br from-amber-400 to-orange-500'],
];
?>

<div x-data="gateMon()" x-init="init()" class="-m-2 space-y-5">
    <!-- hero -->
    <div class="relative overflow-hidden rounded-2xl text-white shadow-lg" style="background: linear-gradient(120deg, #0f2a6b 0%, #1d4ed8 55%, #0ea5e9 100%);">
        <div class="absolute -right-16 -top-20 w-72 h-72 rounded-full bg-white/10"></div>
        <div class="absolute right-40 -bottom-24 w-56 h-56 rounded-full bg-white/5"></div>
        <div class="relative p-5 sm:p-6 flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-widest text-blue-100">
                    <span class="relative flex w-2.5 h-2.5"><span class="absolute inline-flex w-full h-full rounded-full bg-green-300 opacity-75 animate-ping"></span><span class="relative inline-flex w-2.5 h-2.5 rounded-full bg-green-400"></span></span>
                    Live Gate Monitoring
                </div>
                <h1 class="text-2xl sm:text-3xl font-bold mt-1">Monitoring</h1>
                <p class="text-sm text-blue-100 mt-1" x-text="clock"></p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <?php if (! empty($clients)): ?>
                <select x-model="clientId" @change="page = 1; load()" class="rounded-lg border-0 bg-white/15 text-white text-sm py-2 pl-3 pr-8 focus:ring-2 focus:ring-white/60 [&>option]:text-gray-900">
                    <option value="">All clients</option>
                    <?php foreach ($clients as $c): ?><option value="<?= (int) $c['id'] ?>"><?= esc($c['name']) ?></option><?php endforeach; ?>
                </select>
                <?php endif; ?>
                <button type="button" @click="load()" class="px-4 py-2 rounded-lg bg-white/15 hover:bg-white/25 text-sm font-semibold flex items-center gap-1 backdrop-blur">
                    <span class="material-symbols-outlined text-[18px]" :class="loading && 'animate-spin'">refresh</span> Refresh</button>
                <a :href="exportUrl()" class="px-4 py-2 rounded-lg bg-white text-blue-700 hover:bg-blue-50 text-sm font-semibold flex items-center gap-1 shadow"><span class="material-symbols-outlined text-[18px]">download</span> Export</a>
            </div>
        </div>
        <!-- in premise now -->
        <div class="relative px-5 sm:px-6 pb-5 sm:pb-6 grid grid-cols-1 lg:grid-cols-[auto_1fr] gap-5 items-end">
            <button type="button" @click="quick({ status: 'Gate In' })" class="text-left group">
                <p class="text-xs font-semibold uppercase tracking-widest text-blue-100">In Premise Now</p>
                <p class="text-5xl font-extrabold leading-none mt-1 group-hover:underline decoration-2 underline-offset-4" x-text="stats.in_all ?? 0"></p>
            </button>
            <div>
                <div class="flex h-3 rounded-full overflow-hidden bg-white/15">
                    <div class="bg-sky-300 transition-all duration-700" :style="'width:' + share('in_visitor') + '%'"></div>
                    <div class="bg-violet-300 transition-all duration-700" :style="'width:' + share('in_staff') + '%'"></div>
                    <div class="bg-amber-300 transition-all duration-700" :style="'width:' + share('in_vendor') + '%'"></div>
                </div>
                <div class="flex flex-wrap gap-2 mt-3">
                    <?php foreach ([['Visitors', 'in_visitor', 'VISITOR', 'bg-sky-300'], ['Staff', 'in_staff', 'STAFF', 'bg-violet-300'], ['Vendors', 'in_vendor', 'VENDORPASS', 'bg-amber-300']] as [$label, $key, $type, $dot]): ?>
                    <button type="button" @click="quick({ type: '<?= $type ?>', status: 'Gate In' })" class="px-3 py-1.5 rounded-full bg-white/15 hover:bg-white/25 text-sm flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full <?= $dot ?>"></span><?= $label ?> <b x-text="stats.<?= $key ?> ?? 0"></b></button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- totals (click a tile to filter the list) -->
    <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-3">
        <?php foreach ($tiles as [$label, $key, $filter, $icon, $col]): ?>
        <button type="button" @click="quick(<?= $filter ?>)" class="group relative overflow-hidden <?= $card ?> p-4 text-left hover:-translate-y-0.5 hover:shadow-md transition">
            <div class="absolute inset-x-0 top-0 h-1 <?= $tone[$col][1] ?>"></div>
            <span class="inline-flex items-center justify-center w-10 h-10 rounded-xl text-white shadow-sm <?= $tone[$col][1] ?>"><span class="material-symbols-outlined text-[22px]"><?= $icon ?></span></span>
            <p class="mt-3 text-3xl font-extrabold <?= $tone[$col][0] ?>" x-text="stats.<?= $key ?> ?? 0"></p>
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 mt-0.5"><?= $label ?></p>
        </button>
        <?php endforeach; ?>
    </div>

    <!-- charts -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="<?= $card ?> p-4">
            <div class="flex items-center justify-between mb-2"><p class="text-sm font-bold">Current Transactions Per Lane</p>
                <div class="flex gap-3 text-xs text-gray-500"><span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-[#5b6ee1]"></span>In</span><span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-[#22c58b]"></span>Out</span></div></div>
            <div class="h-56"><canvas id="chLane"></canvas></div>
        </div>
        <div class="<?= $card ?> p-4">
            <p class="text-sm font-bold mb-2">Avg Transactions Per Hour (Per Lane)</p>
            <div class="h-56"><canvas id="chHour"></canvas></div>
        </div>
        <div class="<?= $card ?> p-4">
            <div class="flex items-center justify-between mb-2"><p class="text-sm font-bold">Avg Transactions Per Day</p>
                <div class="flex gap-3 text-xs text-gray-500"><span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-[#5b6ee1]"></span>Entry</span><span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-[#22c58b]"></span>Exit</span></div></div>
            <div class="h-56"><canvas id="chDay"></canvas></div>
        </div>
        <div class="<?= $card ?> p-4">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                <p class="text-sm font-bold">Total Transactions</p>
                <div class="flex items-center gap-2">
                    <div class="inline-flex rounded-lg border border-gray-300 dark:border-gray-600 overflow-hidden text-xs font-semibold">
                        <button type="button" @click="period = 'month'; drawTotal()" :class="period === 'month' ? 'bg-primary text-white' : 'hover:bg-gray-50 dark:hover:bg-gray-800'" class="px-3 py-1.5">By Month</button>
                        <button type="button" @click="period = 'week'; drawTotal()" :class="period === 'week' ? 'bg-primary text-white' : 'hover:bg-gray-50 dark:hover:bg-gray-800'" class="px-3 py-1.5">By Week</button>
                    </div>
                    <select x-model="totalType" @change="drawTotal()" class="border border-gray-300 dark:border-gray-600 dark:bg-gray-800 rounded-lg px-2 py-1.5 text-xs"><option value="VISITOR">Visitor</option><option value="VENDORPASS">Vendor</option><option value="STAFF">Staff</option></select>
                </div>
            </div>
            <div class="h-56"><canvas id="chTotal"></canvas></div>
        </div>
    </div>

    <!-- person lookup -->
    <div class="<?= $card ?> p-4" id="personCard">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <p class="text-sm font-bold">Person Movement</p>
            <form @submit.prevent="lookup(personQ)" class="flex w-full sm:w-96">
                <input x-model="personQ" placeholder="IC / Passport / Full Name" class="<?= $in ?> uppercase rounded-r-none">
                <button type="submit" class="px-3 bg-primary text-white rounded-r-lg hover:bg-blue-600"><span class="material-symbols-outlined text-[20px] align-middle">search</span></button>
            </form>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-[11rem_1fr] gap-4">
            <div class="flex flex-col items-center text-center gap-2">
                <div class="relative w-36 h-44 rounded-xl overflow-hidden bg-gradient-to-br from-slate-100 to-slate-200 dark:from-gray-800 dark:to-gray-700 flex items-center justify-center ring-4 ring-primary/10">
                    <span class="material-symbols-outlined text-[64px] text-slate-400">person</span>
                    <img x-show="person?.photo_url" :src="person?.photo_url || ''" onerror="this.style.display='none'" alt="" class="absolute inset-0 w-full h-full object-cover">
                </div>
                <template x-if="person">
                    <div class="text-sm"><p class="font-bold uppercase" x-text="person.name"></p><p class="text-gray-500" x-text="person.ic"></p>
                        <span class="inline-block mt-1 text-xs px-2 py-0.5 rounded-full bg-primary/10 text-primary" x-text="person.type"></span></div>
                </template>
                <p x-show="! person" class="text-xs text-gray-400">Search a person, or click a row in the list below.</p>
            </div>
            <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                <table class="w-full text-left text-sm">
                    <thead class="bg-gray-50 dark:bg-gray-800 text-xs uppercase text-gray-500"><tr><th class="px-3 py-2">Location</th><th class="px-3 py-2">Time In</th><th class="px-3 py-2">Time Out</th><th class="px-3 py-2">Status</th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        <template x-for="m in movements" :key="m.time_in + m.status">
                            <tr><td class="px-3 py-2" x-text="m.location || '-'"></td><td class="px-3 py-2 whitespace-nowrap" x-text="fmt(m.time_in)"></td><td class="px-3 py-2 whitespace-nowrap" x-text="fmt(m.time_out)"></td>
                                <td class="px-3 py-2"><span class="px-2 py-0.5 rounded-full text-xs font-semibold uppercase" :class="pill(m.status)" x-text="m.status"></span></td></tr>
                        </template>
                        <tr x-show="! movements.length"><td colspan="4" class="px-3 py-8 text-center text-gray-400" x-text="personMsg || 'No records available'"></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- transaction list -->
    <div class="<?= $card ?>" id="txList">
        <div class="p-4 border-b border-gray-200 dark:border-gray-800 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <p class="text-sm font-bold">Transaction List</p>
                    <div class="inline-flex rounded-lg border border-gray-300 dark:border-gray-600 overflow-hidden text-sm font-semibold">
                        <button type="button" @click="tab = 'active'; page = 1; load()" :class="tab === 'active' ? 'bg-primary text-white' : 'hover:bg-gray-50 dark:hover:bg-gray-800'" class="px-4 py-1.5">Active</button>
                        <button type="button" @click="tab = 'reject'; page = 1; load()" :class="tab === 'reject' ? 'bg-red-600 text-white' : 'hover:bg-gray-50 dark:hover:bg-gray-800'" class="px-4 py-1.5">Reject</button>
                    </div>
                    <span class="text-xs text-gray-500" x-text="total + ' record(s)'"></span>
                </div>
                <div class="flex flex-wrap gap-2 w-full lg:w-auto">
                    <form @submit.prevent="page = 1; load()" class="flex flex-1 lg:w-96">
                        <input x-model="q" placeholder="IC / Passport / Name / Location / Lane No / Card ID" class="<?= $in ?> rounded-r-none">
                        <button type="submit" class="px-3 bg-primary text-white rounded-r-lg hover:bg-blue-600"><span class="material-symbols-outlined text-[20px] align-middle">search</span></button>
                    </form>
                    <button type="button" @click="adv = ! adv" :class="adv ? 'border-primary text-primary bg-primary/5' : 'border-gray-300 dark:border-gray-600'" class="px-3 py-2 rounded-lg border text-sm font-semibold flex items-center gap-1"><span class="material-symbols-outlined text-[18px]">tune</span> Filters</button>
                    <div class="relative" @click.outside="colMenu = false" @keydown.escape="colMenu = false">
                        <button type="button" @click="colMenu = ! colMenu" :class="colMenu ? 'border-primary text-primary bg-primary/5' : 'border-gray-300 dark:border-gray-600'" class="px-3 py-2 rounded-lg border text-sm font-semibold flex items-center gap-1"><span class="material-symbols-outlined text-[18px]">view_column</span> Columns</button>
                        <div x-show="colMenu" x-cloak class="absolute right-0 top-full mt-2 z-30 w-60 bg-white dark:bg-gray-900 rounded-xl border border-gray-200 dark:border-gray-700 shadow-lg">
                            <div class="flex items-center justify-between px-4 py-2.5 border-b border-gray-100 dark:border-gray-800"><span class="text-sm font-bold">Show columns</span>
                                <button type="button" @click="hiddenCols = []; saveCols()" class="text-xs font-semibold text-primary hover:underline">Show all</button></div>
                            <div class="max-h-72 overflow-y-auto py-1">
                                <?php foreach ($txCols as $k => $l): ?>
                                <label class="flex items-center gap-2.5 px-4 py-1.5 text-sm cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800"><input type="checkbox" :checked="col('<?= $k ?>')" @change="toggleCol('<?= $k ?>')" class="rounded border-gray-300 text-primary focus:ring-primary"> <?= esc($l) ?></label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div x-show="adv" x-cloak class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 pt-1">
                <label class="text-xs text-gray-500">Date From<input x-model="from" type="date" class="<?= $in ?> mt-1"></label>
                <label class="text-xs text-gray-500">Date To<input x-model="to" type="date" class="<?= $in ?> mt-1"></label>
                <label class="text-xs text-gray-500">Status<select x-model="status" class="<?= $in ?> mt-1"><option value="">All</option><option>Gate In</option><option>Gate Out</option><option>Rejected</option></select></label>
                <label class="text-xs text-gray-500">Vehicle Type<select x-model="vehicleType" class="<?= $in ?> mt-1"><option value="">All</option><template x-for="v in vehicleTypes" :key="v"><option :value="v" x-text="v"></option></template></select></label>                
                <label class="text-xs text-gray-500">Type Of Vendor Pass<select x-model="type" class="<?= $in ?> mt-1"><option value="">All</option><option value="VENDORPASS">VENDOR PASS</option><option value="STAFF">STAFF</option><option value="VISITOR">VISITOR</option></select></label>
                <label class="text-xs text-gray-500">Plate Capture<select x-model="plateCategory" class="<?= $in ?> mt-1"><option value="">All</option><option value="registered">Registered</option><option value="tap_only">Registered (Tap Only)</option><option value="unregistered">Unregistered</option></select></label>
                <label class="text-xs text-gray-500">Type<select x-model="driverType" class="<?= $in ?> mt-1"><option value="">All</option><option value="PASSENGER">PASSENGER</option><option value="DRIVER">DRIVER</option></select></label>
                <label class="text-xs text-gray-500">Sort By<select x-model="sort" class="<?= $in ?> mt-1">
                    <option value="">Default</option><option value="la-z">Location A-Z</option><option value="lz-a">Location Z-A</option>
                    <option value="ln-a">Lane No ASC</option><option value="ln-d">Lane No DESC</option><option value="dt-a">Date Time ASC</option><option value="dt-d">Date Time DESC</option>
                    <option value="mr-a">Manual Reason A-Z</option><option value="mr-d">Manual Reason Z-A</option></select></label>
                <div class="sm:col-span-2 lg:col-span-4 flex justify-end gap-2">
                    <button type="button" @click="reset()" class="px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 text-sm">Clear</button>
                    <button type="button" @click="page = 1; load()" class="<?= $btn ?>">Apply</button>
                </div>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-max text-left text-sm">
                <thead class="bg-gray-50 dark:bg-gray-800 text-xs uppercase text-gray-500"><tr>
                    <th class="px-3 py-3">No</th><th class="px-3 py-3"></th><th class="px-3 py-3">Name</th><th x-show="col('driver_type')" class="px-3 py-3">Type</th><th x-show="col('pass_type')" class="px-3 py-3">Type Of Vendor</th><th x-show="col('vehicle_type')" class="px-3 py-3">Type Of Vehicle</th><th x-show="col('time_in')" class="px-3 py-3">Time In</th><th x-show="col('time_out')" class="px-3 py-3">Time Out</th><th x-show="col('ic')" class="px-3 py-3">IC/Passport No</th><th x-show="col('location')" class="px-3 py-3">Location</th>
                    <th x-show="col('in_lane')" class="px-3 py-3">In Lane No</th><th x-show="col('out_lane')" class="px-3 py-3">Out Lane No</th><th x-show="col('card_no')" class="px-3 py-3">Card ID</th><th x-show="col('plate')" class="px-3 py-3">Plate No</th>
                    <th x-show="col('mode_in')" class="px-3 py-3">Mode For In</th><th x-show="col('mode_out')" class="px-3 py-3">Mode For Out</th><th x-show="col('manual_reason')" class="px-3 py-3">Manual Reason</th><th x-show="col('status')" class="px-3 py-3">Status</th>
                </tr></thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    <template x-for="(r, i) in rows" :key="r.tx_key">
                        <tr class="hover:bg-blue-50/50 dark:hover:bg-gray-800 cursor-pointer" @click="lookup(r.ic || r.name)">
                            <td class="px-3 py-2.5 text-gray-500" x-text="(page - 1) * perPage + i + 1"></td>
                            <td class="px-3 py-2.5"><a :href="BASE + '/info/' + r.tx_key" @click.stop title="View Transaction Detail" class="inline-flex p-1 rounded text-primary hover:bg-primary/10"><span class="material-symbols-outlined text-[18px]">visibility</span></a></td>
                            <td class="px-3 py-2.5 uppercase font-semibold" x-text="r.name"></td><td x-show="col('driver_type')" class="px-3 py-2.5" x-text="r.driver_type"></td><td x-show="col('pass_type')" class="px-3 py-2.5" x-text="r.pass_type"></td><td x-show="col('vehicle_type')" class="px-3 py-2.5" x-text="r.vehicle_type"></td>
                            <td x-show="col('time_in')" class="px-3 py-2.5 whitespace-nowrap" x-text="fmt(r.time_in)"></td><td x-show="col('time_out')" class="px-3 py-2.5 whitespace-nowrap" x-text="fmt(r.time_out)"></td>
                            <td x-show="col('ic')" class="px-3 py-2.5 font-mono text-xs" x-text="r.ic"></td><td x-show="col('location')" class="px-3 py-2.5" x-text="r.location || r.out_location"></td>
                            <td x-show="col('in_lane')" class="px-3 py-2.5" x-text="r.in_lane"></td><td x-show="col('out_lane')" class="px-3 py-2.5" x-text="r.out_lane"></td><td x-show="col('card_no')" class="px-3 py-2.5 font-mono text-xs" x-text="r.card_no"></td>
                            <td x-show="col('plate')" class="px-3 py-2.5 whitespace-nowrap"><span class="font-mono text-xs" x-text="r.cap_plate || r.cap_plate_out || r.plate_no"></span><span x-show="(r.cap_category || r.cap_category_out)" class="ml-1 inline-block px-1.5 py-0.5 rounded text-[10px] font-semibold whitespace-nowrap" :class="{'bg-green-100 text-green-700': (r.cap_category || r.cap_category_out) === 'registered', 'bg-blue-100 text-blue-700': (r.cap_category || r.cap_category_out) === 'tap_only', 'bg-red-100 text-red-700': (r.cap_category || r.cap_category_out) === 'unregistered', 'bg-amber-100 text-amber-700': (r.cap_category || r.cap_category_out) === 'pending'}" x-text="({registered: 'Registered', tap_only: 'Tap Only', unregistered: 'Unregistered', pending: 'Waiting For Camera'})[(r.cap_category || r.cap_category_out)]"></span></td>
                            <td x-show="col('mode_in')" class="px-3 py-2.5" x-text="r.mode_in"></td><td x-show="col('mode_out')" class="px-3 py-2.5" x-text="r.mode_out"></td><td x-show="col('manual_reason')" class="px-3 py-2.5" x-text="r.manual_reason"></td>
                            <td x-show="col('status')" class="px-3 py-2.5"><span class="px-2 py-0.5 rounded-full text-xs font-semibold uppercase whitespace-nowrap" :class="pill(r.status)" x-text="r.status"></span></td>
                        </tr>
                    </template>
                    <tr x-show="! rows.length"><td colspan="18" class="px-3 py-10 text-center text-gray-500" x-text="loading ? 'Loading...' : (error || 'No transaction found.')"></td></tr>
                </tbody>
            </table>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 p-4 border-t border-gray-200 dark:border-gray-800">
            <select x-model.number="perPage" @change="page = 1; load()" class="border border-gray-300 dark:border-gray-600 dark:bg-gray-800 rounded-lg px-2 py-1.5 text-sm">
                <option value="10">10 per page</option><option value="20">20 per page</option><option value="30">30 per page</option><option value="40">40 per page</option>
            </select>
            <div class="flex items-center gap-1">
                <button type="button" @click="go(page - 1)" :disabled="page <= 1" class="w-9 h-9 rounded-lg border border-gray-300 dark:border-gray-600 disabled:opacity-40"><span class="material-symbols-outlined text-[18px] align-middle">chevron_left</span></button>
                <template x-for="p in pageList()" :key="p"><button type="button" @click="go(p)" :class="p === page ? 'bg-primary text-white border-primary' : 'border-gray-300 dark:border-gray-600'" class="w-9 h-9 rounded-lg border text-sm" x-text="p"></button></template>
                <button type="button" @click="go(page + 1)" :disabled="page >= pages" class="w-9 h-9 rounded-lg border border-gray-300 dark:border-gray-600 disabled:opacity-40"><span class="material-symbols-outlined text-[18px] align-middle">chevron_right</span></button>
            </div>
        </div>
    </div>
</div>
<style>[x-cloak]{display:none!important}</style>

<script>
function gateMon() {
    const BASE = '<?= base_url('monitoring') ?>';
    const COLS_KEY = 'monitoring_hidden_cols_<?= (int) session()->get('user_id') ?>';
    const charts = {};
    // light cards: grey labels, faint horizontal grid, legend shown in the card header
    const axis = { ticks: { color: '#6b7280', font: { size: 10 } }, grid: { display: false }, border: { display: false } };
    const opts = { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, elements: { point: { radius: 3, hoverRadius: 5 }, line: { borderWidth: 2.5 } },
        scales: { x: axis, y: Object.assign({ beginAtZero: true }, axis, { grid: { color: 'rgba(148,163,184,.18)' } }) } };
    const fade = (hex, a) => { const n = parseInt(hex.slice(1), 16); return `rgba(${n >> 16},${(n >> 8) & 255},${n & 255},${a})`; };
    const area = (ctx, hex) => { const g = ctx.chart.ctx.createLinearGradient(0, 0, 0, ctx.chart.height); g.addColorStop(0, fade(hex, .35)); g.addColorStop(1, fade(hex, 0)); return g; };
    const draw = (id, type, labels, sets) => {
        if (charts[id]) { charts[id].destroy(); }
        sets.forEach(s => { const c = s.borderColor; if (type === 'bar') { s.backgroundColor = c; s.borderRadius = 6; s.maxBarThickness = 22; } else { s.fill = true; s.tension = .35; s.backgroundColor = ctx => area(ctx, c); s.pointBackgroundColor = '#fff'; s.pointBorderWidth = 2; } });
        charts[id] = new Chart(document.getElementById(id), { type, data: { labels, datasets: sets }, options: opts });
    };
    const IN = '#5b6ee1', OUT = '#22c58b';
    // lane names are long ("2. OPERATION OFFICE STAIRCASE"): keep the axis readable, full name in the tooltip title
    const short = l => String(l).length > 14 ? String(l).slice(0, 13) + '…' : l;
    return {
        q: '', from: '', to: '', status: '', type: '', sort: '', tab: 'active', oow: '', adv: false, clientId: '', lane: '', BASE,
        driverType: '', vehicleType: '', vehicleTypes: [], plateCategory: '',
        page: 1, pages: 1, perPage: 10, total: 0, rows: [], loading: false, error: '',
        stats: { visitor: 0, staff: 0, vendor: 0, denied: 0, out_of_window: 0, in_visitor: 0, in_staff: 0, in_vendor: 0, in_all: 0 },
        lanes: [], chartData: null, period: 'month', totalType: 'VISITOR',
        personQ: '', person: null, movements: [], personMsg: '',
        clock: '',
        // ticked columns, remembered in this browser for the logged-in user
        colMenu: false, hiddenCols: (() => { try { const v = JSON.parse(localStorage.getItem(COLS_KEY)); return Array.isArray(v) ? v : []; } catch (e) { return []; } })(),
        col(k) { return ! this.hiddenCols.includes(k); },
        toggleCol(k) { this.hiddenCols = this.col(k) ? [...this.hiddenCols, k] : this.hiddenCols.filter(x => x !== k); this.saveCols(); },
        saveCols() { try { localStorage.setItem(COLS_KEY, JSON.stringify(this.hiddenCols)); } catch (e) {} },
        init() { const tick = () => this.clock = new Date().toLocaleString('en-GB', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false }); tick(); setInterval(tick, 1000); this.load(); },
        share(k) { const t = (+this.stats.in_visitor || 0) + (+this.stats.in_staff || 0) + (+this.stats.in_vendor || 0); return t ? Math.round((+this.stats[k] || 0) * 100 / t) : 0; },
        fmt(t) { if (!t) return '-'; const d = new Date(t.replace(' ', 'T')); return isNaN(d) ? t : d.toLocaleString('en-GB', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false }).replace(',', ''); },
        query(extra) {
            const p = new URLSearchParams(Object.assign({ q: this.q, from: this.from, to: this.to, status: this.status, type: this.type, driver_type: this.driverType, vehicle_type: this.vehicleType, plate_category: this.plateCategory, sort: this.sort, tab: this.tab, client_id: this.clientId, lane: this.lane, oow: this.oow, page: this.page, per_page: this.perPage }, extra || {}));
            return p.toString();
        },
        pill(s) { return s === 'Rejected' ? 'bg-red-100 text-red-700' : (s === 'Gate In' ? 'bg-green-100 text-green-700' : (s === 'Gate Out' ? 'bg-gray-100 text-gray-700' : 'bg-blue-100 text-blue-700')); },
        exportUrl() { return BASE + '/export?' + this.query(); },
        quick(o) {
            const today = new Date().toISOString().slice(0, 10);
            this.q = ''; this.sort = ''; this.page = 1;
            this.type = o.type || ''; this.status = o.status || ''; this.tab = o.tab || 'active'; this.oow = o.oow || '';
            this.from = o.today ? today : ''; this.to = o.today ? today : '';
            this.adv = !!(this.type || this.status || this.from || this.oow);
            this.load();
            document.getElementById('txList')?.scrollIntoView({ behavior: 'smooth' });
        },
        reset() { this.q = this.from = this.to = this.status = this.type = this.sort = this.oow = this.driverType = this.vehicleType = this.plateCategory = ''; this.page = 1; this.load(); },
        go(p) { if (p < 1 || p > this.pages) return; this.page = p; this.load(); },
        pageList() { const out = []; for (let p = Math.max(1, this.page - 2); p <= Math.min(this.pages, this.page + 2); p++) out.push(p); return out; },
        load() {
            this.loading = true; this.error = '';
            fetch(BASE + '/data?' + this.query(), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => r.json())
                .then(res => {
                    this.loading = false;
                    if (!res.success) { this.rows = []; this.error = res.message || 'Could not load.'; return; }
                    this.rows = res.rows; this.total = res.total; this.pages = res.pages; this.page = res.page; this.stats = res.stats;
                    this.vehicleTypes = res.vehicle_types || [];
                    this.chartData = res.charts; this.lanes = res.charts.lanes;
                    this.$nextTick(() => this.drawCharts());
                })
                .catch(() => { this.loading = false; this.rows = []; this.error = 'Could not reach the server.'; });
        },
        drawCharts() {
            const c = this.chartData; if (!c || typeof Chart === 'undefined') return;
            const d = (label, data, color, fill) => ({ label, data, backgroundColor: color, borderColor: color, tension: 0, fill: !!fill });
            draw('chLane', 'bar', c.per_lane.labels.map(short), [d('In', c.per_lane.in, IN), d('Out', c.per_lane.out, OUT)]);
            draw('chHour', 'line', c.per_hour.labels.map(short), [d('Avg / hour', c.per_hour.data, IN)]);
            draw('chDay', 'line', c.per_day.labels, [d('Entry', c.per_day.in, IN), d('Exit', c.per_day.out, OUT)]);
            this.drawTotal();
        },
        drawTotal() {
            const c = this.chartData; if (!c || typeof Chart === 'undefined') return;
            const t = c.total, labels = this.period === 'month' ? t.month : t.week;
            draw('chTotal', 'line', labels, [{ label: 'Transactions', data: t.series[this.totalType][this.period], borderColor: IN, backgroundColor: IN, tension: 0 }]);
        },
        lookup(term) {
            term = (term || '').trim(); if (!term) return;
            this.personQ = term; this.personMsg = '';
            fetch(BASE + '/person?q=' + encodeURIComponent(term) + '&client_id=' + encodeURIComponent(this.clientId), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => r.json())
                .then(res => {
                    if (!res.success || !res.found) { this.person = null; this.movements = []; this.personMsg = res.message || 'No record found.'; return; }
                    this.person = res.person; this.movements = res.rows;
                    document.getElementById('personCard')?.scrollIntoView({ behavior: 'smooth' });
                })
                .catch(() => { this.person = null; this.movements = []; this.personMsg = 'Could not reach the server.'; });
        },
    };
}
</script>

<?= view('staffs/_layout_bottom') ?>

<div>
    {{-- Loading Overlay --}}
    @if(!$metricsLoaded)
    <div class="fixed inset-0 bg-gray-900/50 backdrop-blur-sm z-50 flex items-center justify-center">
        <div class="bg-white rounded-lg p-8 shadow-2xl">
            <div class="flex flex-col items-center space-y-4">
                <svg class="animate-spin h-12 w-12 text-blue-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <p class="text-lg font-semibold text-gray-700">Loading Analytics...</p>
            </div>
        </div>
    </div>
    @endif

    <div class="space-y-6">
        {{-- Header Section with Enhanced Filters --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
                {{-- Title --}}
                <div>
                    <h1 class="text-3xl font-bold text-gray-900">Sales Analytics Dashboard</h1>
                    <p class="text-sm text-gray-500 mt-1">
                        {{ \Carbon\Carbon::parse($startDate)->format('M d, Y') }} – {{ \Carbon\Carbon::parse($endDate)->format('M d, Y') }}
                    </p>
                </div>

                {{-- Filter Controls --}}
                <div class="flex flex-col sm:flex-row gap-3 items-stretch sm:items-center">
                    {{-- Quick Timeframe Buttons --}}
                    <div class="flex flex-wrap gap-2">
                        <button wire:click="$set('timeframe', '7d')" 
                                class="px-4 py-2 rounded-lg text-sm font-medium transition-all duration-200 
                                       {{ $timeframe === '7d' ? 'bg-blue-600 text-white shadow-md' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                            7 Days
                        </button>
                        <button wire:click="$set('timeframe', '30d')" 
                                class="px-4 py-2 rounded-lg text-sm font-medium transition-all duration-200 
                                       {{ $timeframe === '30d' ? 'bg-blue-600 text-white shadow-md' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                            30 Days
                        </button>
                        <button wire:click="$set('timeframe', '90d')" 
                                class="px-4 py-2 rounded-lg text-sm font-medium transition-all duration-200 
                                       {{ $timeframe === '90d' ? 'bg-blue-600 text-white shadow-md' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                            90 Days
                        </button>
                        <button wire:click="$set('timeframe', 'month')" 
                                class="px-4 py-2 rounded-lg text-sm font-medium transition-all duration-200 
                                       {{ $timeframe === 'month' ? 'bg-blue-600 text-white shadow-md' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                            This Month
                        </button>
                        <button wire:click="$set('timeframe', 'year')" 
                                class="px-4 py-2 rounded-lg text-sm font-medium transition-all duration-200 
                                       {{ $timeframe === 'year' ? 'bg-blue-600 text-white shadow-md' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                            This Year
                        </button>
                    </div>

                    {{-- Custom Date Range Toggle --}}
                    <button wire:click="$set('timeframe', 'custom')" 
                            class="px-4 py-2 rounded-lg text-sm font-medium transition-all duration-200 flex items-center gap-2
                                   {{ $timeframe === 'custom' ? 'bg-purple-600 text-white shadow-md' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                        </svg>
                        Custom Range
                    </button>

                    {{-- Specific Month Toggle --}}
                    <button wire:click="$set('timeframe', 'specific_month')" 
                            class="px-4 py-2 rounded-lg text-sm font-medium transition-all duration-200 flex items-center gap-2
                                   {{ $timeframe === 'specific_month' ? 'bg-purple-600 text-white shadow-md' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path>
                        </svg>
                        Select Month
                    </button>

                    {{-- Download CSV --}}
                    <button wire:click="exportCsv" 
                            class="px-4 py-2 rounded-lg text-sm font-medium transition-all duration-200 flex items-center gap-2 bg-green-600 text-white shadow-md hover:bg-green-700">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                        </svg>
                        Download CSV
                    </button>
                </div>
            </div>

            {{-- Custom Date Range Picker --}}
            @if($timeframe === 'custom')
            <div class="mt-6 p-4 bg-purple-50 rounded-lg border-2 border-purple-200">
                <div class="flex flex-col sm:flex-row gap-4 items-end">
                    <div class="flex-1">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Start Date</label>
                        <input type="date" 
                               wire:model.live="startDate"
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                    </div>
                    <div class="flex-1">
                        <label class="block text-sm font-medium text-gray-700 mb-2">End Date</label>
                        <input type="date" 
                               wire:model.live="endDate"
                               class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                    </div>
                    <button wire:click="loadMetrics" 
                            class="px-6 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 transition-colors font-medium whitespace-nowrap">
                        Apply Filter
                    </button>
                </div>
            </div>
            @endif

            {{-- Specific Month Picker --}}
            @if($timeframe === 'specific_month')
            <div class="mt-6 p-4 bg-purple-50 rounded-lg border-2 border-purple-200">
                <div class="flex flex-col sm:flex-row gap-4 items-end">
                    <div class="flex-1">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Select Month</label>
                        <select wire:model.live="selectedMonth"
                                class="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-purple-500 focus:border-transparent">
                            <option value="">Choose a month...</option>
                            @foreach($availableMonths as $month)
                                <option value="{{ $month }}">{{ \Carbon\Carbon::parse($month . '-01')->format('F Y') }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button wire:click="loadMetrics" 
                            class="px-6 py-2 bg-purple-600 text-white rounded-lg hover:bg-purple-700 transition-colors font-medium whitespace-nowrap">
                        Load Data
                    </button>
                </div>
            </div>
            @endif
        </div>

        {{-- Metrics Grid --}}
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
            {{-- Revenue Card --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 hover:shadow-md transition-shadow">
                <div class="flex items-start justify-between">
                    <div class="flex-1">
                        <p class="text-sm font-medium text-gray-600">Drink Sales</p>
                        <p class="text-3xl font-bold text-gray-900 mt-2">GH₵ {{ number_format($drinksTotal, 2) }}</p>
                        <p class="text-xs text-gray-500 mt-1">Avg daily: GH₵ {{ number_format($averageDailyRevenue, 2) }}</p>
                    </div>
                    <div class="flex items-center gap-1 px-2 py-1 rounded-full text-xs font-medium
                                {{ $revenueGrowth >= 0 ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">
                        <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                            @if($revenueGrowth >= 0)
                            <path fill-rule="evenodd" d="M5.293 7.707a1 1 0 010-1.414l4-4a1 1 0 011.414 0l4 4a1 1 0 01-1.414 1.414L11 5.414V17a1 1 0 11-2 0V5.414L6.707 7.707a1 1 0 01-1.414 0z" clip-rule="evenodd"></path>
                            @else
                            <path fill-rule="evenodd" d="M14.707 12.293a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 111.414-1.414L9 14.586V3a1 1 0 012 0v11.586l2.293-2.293a1 1 0 011.414 0z" clip-rule="evenodd"></path>
                            @endif
                        </svg>
                        {{ abs($revenueGrowth) }}%
                    </div>
                </div>
            </div>


            {{-- Profit Card --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 hover:shadow-md transition-shadow">
                <div class="flex items-start justify-between">
                    <div class="flex-1">
                        <p class="text-sm font-medium text-gray-600">Gross Profit</p>
                        <p class="text-3xl font-bold text-gray-900 mt-2">GH₵ {{ number_format($totalProfit, 2) }}</p>
                        <p class="text-xs text-gray-500 mt-1">Margin: {{ number_format($grossProfitMargin, 1) }}% (Avg: {{ number_format($averageProfitMargin, 1) }}%)</p>
                        <p class="text-xs text-gray-500 mt-1">Drinks GH₵ {{ number_format($drinksProfit, 2) }} + Snooker GH₵ {{ number_format($snookerProfit, 2) }}</p>
                    </div>
                    <div class="flex items-center gap-1 px-2 py-1 rounded-full text-xs font-medium
                                {{ $profitGrowth >= 0 ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">
                        <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                            @if($profitGrowth >= 0)
                            <path fill-rule="evenodd" d="M5.293 7.707a1 1 0 010-1.414l4-4a1 1 0 011.414 0l4 4a1 1 0 01-1.414 1.414L11 5.414V17a1 1 0 11-2 0V5.414L6.707 7.707a1 1 0 01-1.414 0z" clip-rule="evenodd"></path>
                            @else
                            <path fill-rule="evenodd" d="M14.707 12.293a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 111.414-1.414L9 14.586V3a1 1 0 012 0v11.586l2.293-2.293a1 1 0 011.414 0z" clip-rule="evenodd"></path>
                            @endif
                        </svg>
                        {{ abs($profitGrowth) }}%
                    </div>
                </div>
            </div>

            {{-- Units Sold Card --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 hover:shadow-md transition-shadow">
                <div class="flex items-start justify-between">
                    <div class="flex-1">
                        <p class="text-sm font-medium text-gray-600">Units Sold</p>
                        <p class="text-3xl font-bold text-gray-900 mt-2">{{ number_format($totalItemsSold) }}</p>
                    </div>
                    <div class="flex items-center gap-1 px-2 py-1 rounded-full text-xs font-medium
                                {{ $itemsSoldGrowth >= 0 ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">
                        <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                            @if($itemsSoldGrowth >= 0)
                            <path fill-rule="evenodd" d="M5.293 7.707a1 1 0 010-1.414l4-4a1 1 0 011.414 0l4 4a1 1 0 01-1.414 1.414L11 5.414V17a1 1 0 11-2 0V5.414L6.707 7.707a1 1 0 01-1.414 0z" clip-rule="evenodd"></path>
                            @else
                            <path fill-rule="evenodd" d="M14.707 12.293a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 111.414-1.414L9 14.586V3a1 1 0 012 0v11.586l2.293-2.293a1 1 0 011.414 0z" clip-rule="evenodd"></path>
                            @endif
                        </svg>
                        {{ abs($itemsSoldGrowth) }}%
                    </div>
                </div>
            </div>

            {{-- Food Sales Card --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 hover:shadow-md transition-shadow">
                <div class="flex items-start justify-between">
                    <div class="flex-1">
                        <p class="text-sm font-medium text-gray-600">Food Sales</p>
                        <p class="text-3xl font-bold text-gray-900 mt-2">GH₵ {{ number_format($totalFoodSales, 2) }}</p>
                        <p class="text-xs text-gray-600 mt-1" data-testid="food-sales-breakdown">
                            In-person GH₵ {{ number_format($foodSalesInPerson, 2) }} &middot; Online GH₵ {{ number_format($foodSalesOnline, 2) }}
                        </p>
                        <p class="text-xs text-gray-500 mt-1">Avg daily: GH₵ {{ number_format($averageDailyFoodSales, 2) }}</p>
                    </div>
                    <div class="flex items-center gap-1 px-2 py-1 rounded-full text-xs font-medium
                                {{ $foodSalesGrowth >= 0 ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">
                        <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20">
                            @if($foodSalesGrowth >= 0)
                            <path fill-rule="evenodd" d="M5.293 7.707a1 1 0 010-1.414l4-4a1 1 0 011.414 0l4 4a1 1 0 01-1.414 1.414L11 5.414V17a1 1 0 11-2 0V5.414L6.707 7.707a1 1 0 01-1.414 0z" clip-rule="evenodd"></path>
                            @else
                            <path fill-rule="evenodd" d="M14.707 12.293a1 1 0 010 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 111.414-1.414L9 14.586V3a1 1 0 012 0v11.586l2.293-2.293a1 1 0 011.414 0z" clip-rule="evenodd"></path>
                            @endif
                        </svg>
                        {{ abs($foodSalesGrowth) }}%
                    </div>
                </div>
            </div>

                        {{-- Snooker Card --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 hover:shadow-md transition-shadow">
                <div class="flex items-start justify-between">
                    <div class="flex-1">
                        <p class="text-sm font-medium text-gray-600">Snooker Sales</p>
                        <p class="text-3xl font-bold text-gray-900 mt-2">GH₵ {{ number_format($totalSnooker, 2) }}</p>
                        <p class="text-xs text-gray-500 mt-1">Avg daily: GH₵ {{ number_format($averageDailySnookerSales, 2) }}</p>
                    </div>
                    <div class="w-10 h-10 bg-emerald-100 rounded-lg flex items-center justify-center flex-shrink-0">
                        <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <circle cx="12" cy="12" r="10" stroke-width="2"/>
                            <circle cx="12" cy="12" r="3" stroke-width="2"/>
                        </svg>
                    </div>
                </div>
            </div>
        </div>

        {{-- Food Profit & Loss: what was sold against the foodstuff bought to make it --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-2 mb-4">
                <div>
                    <h3 class="text-lg font-semibold text-gray-900">Food Profit &amp; Loss</h3>
                    <p class="text-sm text-gray-500">Foodstuff bought against food sold in this period.</p>
                </div>
                <span class="px-3 py-1 rounded-full text-sm font-bold {{ $foodProfit >= 0 ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">
                    {{ $foodProfit >= 0 ? 'Profit' : 'Loss' }}: GH₵ {{ number_format(abs($foodProfit), 2) }}
                </span>
            </div>

            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="p-4 bg-emerald-50 rounded-lg">
                    <p class="text-sm text-gray-600">Food Revenue</p>
                    <p class="text-2xl font-bold text-emerald-700">GH₵ {{ number_format($foodRevenue, 2) }}</p>
                    <p class="text-xs text-gray-600 mt-1" data-testid="food-revenue-breakdown">In-person GH₵ {{ number_format($foodSalesInPerson, 2) }} &middot; Online GH₵ {{ number_format($foodSalesOnline, 2) }}</p>
                    <p class="text-xs text-gray-500 mt-1">Food sold in this period</p>
                </div>
                <div class="p-4 bg-red-50 rounded-lg">
                    <p class="text-sm text-gray-600">Foodstuff Purchases</p>
                    <p class="text-2xl font-bold text-red-700">GH₵ {{ number_format($foodCost, 2) }}</p>
                    <p class="text-xs text-gray-500 mt-1">{{ $foodPurchasesCount }} {{ \Illuminate\Support\Str::plural('purchase', $foodPurchasesCount) }}</p>
                </div>
                <div class="p-4 {{ $foodProfit >= 0 ? 'bg-green-50' : 'bg-red-50' }} rounded-lg">
                    <p class="text-sm text-gray-600">{{ $foodProfit >= 0 ? 'Profit' : 'Loss' }}</p>
                    <p class="text-2xl font-bold {{ $foodProfit >= 0 ? 'text-green-700' : 'text-red-700' }}">GH₵ {{ number_format(abs($foodProfit), 2) }}</p>
                    <p class="text-xs text-gray-500 mt-1">Revenue &minus; foodstuff</p>
                </div>
                <div class="p-4 bg-gray-50 rounded-lg">
                    <p class="text-sm text-gray-600">Food Margin</p>
                    <p class="text-2xl font-bold {{ $foodMargin >= 0 ? 'text-gray-900' : 'text-red-700' }}">{{ number_format($foodMargin, 1) }}%</p>
                    <p class="text-xs text-gray-500 mt-1">Avg daily profit: GH₵ {{ number_format($averageDailyFoodProfit, 2) }}</p>
                </div>
            </div>
        </div>

        {{-- Sales by Channel: in-person and online, food and drinks --}}
        @php
            $channelTotal = (float) ($channelSales['total'] ?? 0);
            $channelParts = [
                ['label' => 'In-person drinks', 'key' => 'drinks_in_person', 'class' => 'bg-sky-500'],
                ['label' => 'In-person food', 'key' => 'food_in_person', 'class' => 'bg-amber-400'],
                ['label' => 'Online food', 'key' => 'online_food', 'class' => 'bg-emerald-500'],
                ['label' => 'Online drinks', 'key' => 'online_drinks', 'class' => 'bg-teal-300'],
            ];
            $channelRows = [
                ['In-person drinks', 'drinks_in_person', false],
                ['In-person food', 'food_in_person', false],
                ['In-person total', 'in_person', true],
                ['Online food', 'online_food', false],
                ['Online drinks', 'online_drinks', false],
                ['Online total', 'online', true],
                ['Total revenue', 'total', true],
            ];
        @endphp
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6 mb-6" data-testid="sales-by-channel">
            <div class="flex flex-wrap items-start justify-between gap-4 mb-6">
                <div>
                    <h3 class="text-lg font-semibold text-gray-900">Sales by Channel</h3>
                    <p class="text-sm text-gray-500">In-person drinks and food, plus online orders (food and drinks), make up the total revenue.</p>
                </div>
                <div class="text-right">
                    <p class="text-sm text-gray-600">Total revenue</p>
                    <p class="text-3xl font-bold text-gray-900" data-testid="total-revenue">GH₵ {{ number_format($channelTotal, 2) }}</p>
                    <div class="flex justify-end items-center gap-2 mt-1">
                        <x-growth-badge :value="$channelGrowth['total'] ?? 0" />
                        <span class="text-xs text-gray-500">vs previous period</span>
                    </div>
                </div>
            </div>

            {{-- Share of revenue by channel --}}
            <div class="flex w-full h-4 rounded-full overflow-hidden bg-gray-100 mb-3">
                @foreach ($channelParts as $part)
                    @php
                        $share = $channelTotal > 0 ? ((float) ($channelSales[$part['key']] ?? 0)) / $channelTotal * 100 : 0;
                    @endphp
                    <div class="{{ $part['class'] }} h-full" style="width: {{ $share }}%" title="{{ $part['label'] }}: {{ round($share, 1) }}%"></div>
                @endforeach
            </div>
            <div class="flex flex-wrap gap-x-5 gap-y-1 text-xs text-gray-600 mb-6">
                @foreach ($channelParts as $part)
                    <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full {{ $part['class'] }}"></span>{{ $part['label'] }}</span>
                @endforeach
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-sm" data-testid="channel-table">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Channel</th>
                            <th class="px-3 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Revenue</th>
                            <th class="px-3 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Share</th>
                            <th class="px-3 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Previous period</th>
                            <th class="px-3 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Change</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($channelRows as [$label, $key, $bold])
                            <tr class="{{ $bold ? 'font-semibold bg-gray-50/60' : '' }}" data-testid="channel-{{ $key }}">
                                <td class="px-3 py-2 text-gray-800">{{ $label }}</td>
                                <td class="px-3 py-2 text-right text-gray-900">GH₵ {{ number_format((float) ($channelSales[$key] ?? 0), 2) }}</td>
                                <td class="px-3 py-2 text-right text-gray-600">{{ $channelTotal > 0 ? round(((float) ($channelSales[$key] ?? 0)) / $channelTotal * 100, 1) : 0 }}%</td>
                                <td class="px-3 py-2 text-right text-gray-500">GH₵ {{ number_format((float) ($channelSalesPrevious[$key] ?? 0), 2) }}</td>
                                <td class="px-3 py-2 text-right"><x-growth-badge :value="$channelGrowth[$key] ?? 0" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Orders: online against in-person --}}
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mt-6">
                <div class="p-4 bg-emerald-50 rounded-lg">
                    <p class="text-sm text-gray-600">Online orders</p>
                    <p class="text-2xl font-bold text-emerald-700" data-testid="online-orders">{{ number_format((int) ($channelSales['online_orders'] ?? 0)) }}</p>
                    <div class="flex items-center gap-2 mt-1">
                        <x-growth-badge :value="$channelGrowth['online_orders'] ?? 0" />
                        <span class="text-xs text-gray-500">vs previous</span>
                    </div>
                </div>
                <div class="p-4 bg-sky-50 rounded-lg">
                    <p class="text-sm text-gray-600">In-person orders</p>
                    <p class="text-2xl font-bold text-sky-700" data-testid="in-person-orders">{{ number_format((int) ($channelSales['in_person_orders'] ?? 0)) }}</p>
                    <div class="flex items-center gap-2 mt-1">
                        <x-growth-badge :value="$channelGrowth['in_person_orders'] ?? 0" />
                        <span class="text-xs text-gray-500">vs previous</span>
                    </div>
                </div>
                <div class="p-4 bg-gray-50 rounded-lg">
                    <p class="text-sm text-gray-600">Online to in-person ratio</p>
                    <p class="text-2xl font-bold text-gray-900" data-testid="order-ratio">
                        @if (($channelSales['in_person_per_online'] ?? null) !== null)
                            1 : {{ number_format((float) $channelSales['in_person_per_online'], 1) }}
                        @else
                            &ndash;
                        @endif
                    </p>
                    <p class="text-xs text-gray-500 mt-1">Online orders : in-person orders, in this period.</p>
                </div>
                <div class="p-4 bg-gray-50 rounded-lg">
                    <p class="text-sm text-gray-600">Online share of revenue</p>
                    <p class="text-2xl font-bold text-gray-900" data-testid="online-share">{{ number_format((float) ($channelSales['online_share'] ?? 0), 1) }}%</p>
                    <p class="text-xs text-gray-500 mt-1">Average online order: GH₵ {{ number_format((float) ($channelSales['average_online_order'] ?? 0), 2) }}</p>
                </div>
            </div>

            {{-- Online orders in detail --}}
            <div class="mt-8 border-t border-gray-100 pt-6" data-testid="online-detail">
                <h4 class="text-base font-semibold text-gray-900 mb-4">Online orders in detail</h4>

                @if (($onlineDetail['orders'] ?? 0) === 0)
                    <p class="text-sm text-gray-500">No paid online orders in this period.</p>
                @else
                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                        <div class="p-4 border border-gray-200 rounded-lg">
                            <p class="text-sm text-gray-600">Checkouts paid</p>
                            <p class="text-2xl font-bold text-gray-900">{{ number_format((float) $onlineDetail['paid_rate'], 1) }}%</p>
                            <p class="text-xs text-gray-500 mt-1">{{ $onlineDetail['paid_started'] }} of {{ $onlineDetail['started'] }} started were paid. {{ $onlineDetail['abandoned'] }} cancelled unpaid.</p>
                        </div>
                        <div class="p-4 border border-gray-200 rounded-lg">
                            <p class="text-sm text-gray-600">Pickup</p>
                            <p class="text-2xl font-bold text-gray-900">{{ number_format($onlineDetail['pickup']['orders']) }}</p>
                            <p class="text-xs text-gray-500 mt-1">GH₵ {{ number_format($onlineDetail['pickup']['revenue'], 2) }}</p>
                        </div>
                        <div class="p-4 border border-gray-200 rounded-lg">
                            <p class="text-sm text-gray-600">Delivery</p>
                            <p class="text-2xl font-bold text-gray-900">{{ number_format($onlineDetail['delivery']['orders']) }}</p>
                            <p class="text-xs text-gray-500 mt-1">GH₵ {{ number_format($onlineDetail['delivery']['revenue'], 2) }}</p>
                        </div>
                        <div class="p-4 border border-gray-200 rounded-lg">
                            <p class="text-sm text-gray-600">Repeat customers</p>
                            <p class="text-2xl font-bold text-gray-900">{{ number_format((float) $onlineDetail['repeat_rate'], 1) }}%</p>
                            <p class="text-xs text-gray-500 mt-1">{{ $onlineDetail['repeat_customers'] }} of {{ $onlineDetail['customers'] }} ordered more than once</p>
                        </div>
                    </div>

                    @if (! empty($channelHighlights))
                        <div class="mb-6 p-4 bg-blue-50 rounded-lg">
                            <p class="text-sm font-semibold text-blue-900 mb-2">What stands out</p>
                            <ul class="list-disc list-inside text-sm text-blue-900 space-y-1">
                                @foreach ($channelHighlights as $line)
                                    <li>{{ $line }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                        {{-- Revenue by day: in-person (bottom) and online (top) --}}
                        <div>
                            <p class="text-sm font-medium text-gray-700 mb-2">Revenue by day</p>
                            @php
                                $dayMax = max(1, collect($channelDaily)->max(fn ($d) => $d['in_person'] + $d['online']));
                            @endphp
                            <div class="flex items-end gap-px h-40 overflow-x-auto">
                                @foreach ($channelDaily as $day)
                                    @php
                                        $inPx = round($day['in_person'] / $dayMax * 160);
                                        $onPx = round($day['online'] / $dayMax * 160);
                                    @endphp
                                    <div class="flex flex-col justify-end flex-1 min-w-[6px] h-full"
                                         title="{{ $day['date'] }} · in-person GH₵ {{ number_format($day['in_person'], 2) }} · online GH₵ {{ number_format($day['online'], 2) }} ({{ $day['online_orders'] }} orders)">
                                        <div class="bg-emerald-500 rounded-t-sm" style="height: {{ $onPx }}px"></div>
                                        <div class="bg-sky-500" style="height: {{ $inPx }}px"></div>
                                    </div>
                                @endforeach
                            </div>
                            <p class="text-xs text-gray-500 mt-2">
                                <span class="inline-block w-2 h-2 rounded-full bg-sky-500 align-middle"></span> In-person
                                <span class="inline-block w-2 h-2 rounded-full bg-emerald-500 align-middle ml-2"></span> Online
                            </p>
                        </div>

                        {{-- Online orders by hour of the day --}}
                        <div>
                            <p class="text-sm font-medium text-gray-700 mb-2">Online orders by hour</p>
                            @php
                                $hourMax = max(1, collect($onlineDetail['by_hour'])->max('orders'));
                            @endphp
                            <div class="flex items-end gap-px h-40">
                                @foreach ($onlineDetail['by_hour'] as $hour)
                                    <div class="flex-1 bg-emerald-400 rounded-t-sm min-h-px"
                                         style="height: {{ round($hour['orders'] / $hourMax * 160) }}px"
                                         title="{{ sprintf('%02d:00', $hour['hour']) }}: {{ $hour['orders'] }} orders, GH₵ {{ number_format($hour['revenue'], 2) }}"></div>
                                @endforeach
                            </div>
                            <div class="flex justify-between text-[10px] text-gray-500 mt-1">
                                <span>00:00</span><span>06:00</span><span>12:00</span><span>18:00</span><span>23:00</span>
                            </div>
                        </div>
                    </div>

                    {{-- Online items --}}
                    <p class="text-sm font-medium text-gray-700 mb-2">Top online items</p>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm" data-testid="online-top-products">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Item</th>
                                    <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Type</th>
                                    <th class="px-3 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Sold</th>
                                    <th class="px-3 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Revenue</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse ($onlineDetail['top_products'] as $item)
                                    <tr>
                                        <td class="px-3 py-2 text-gray-800">{{ $item['name'] }}</td>
                                        <td class="px-3 py-2 text-gray-600 capitalize">{{ $item['station'] }}</td>
                                        <td class="px-3 py-2 text-right text-gray-900">{{ number_format($item['quantity']) }}</td>
                                        <td class="px-3 py-2 text-right text-gray-900">GH₵ {{ number_format($item['revenue'], 2) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="px-3 py-6 text-center text-sm text-gray-500">No items yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        {{-- Charts Section (Lazy Loaded) --}}
        @if(!$chartsLoaded)
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-12">
            <div class="text-center">
                <button wire:click="loadCharts" 
                        class="px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors font-medium">
                    Load Charts & Detailed Analytics
                </button>
                <p class="text-sm text-gray-500 mt-2">Click to load visualizations and product performance data</p>
            </div>
        </div>
        @else
        {{-- Charts Grid --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">


            {{-- Daily Collection Discrepancies --}}
<div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
    <h3 class="text-lg font-semibold text-gray-900 mb-4">
        Daily Collection Discrepancies
    </h3>

    <p class="text-sm text-gray-600 mb-4">
        Total Loss:
        <span
            class="font-semibold text-lg
                {{ $netLosses < 0 ? 'text-red-500' : ($netLosses > 0 ? 'text-green-400' : 'text-gray-400') }}
">
            GH₵ {{ number_format($netLosses, 2) }}
        </span>
        •
        On the House:
        <span class="font-semibold text-lg text-amber-500">
            GH₵ {{ number_format($totalOnTheHouse, 2) }}
        </span>
    </p>
    @if ($debtRecovered > 0)
        <p class="text-xs text-gray-500 -mt-2 mb-4">
            Before debt payments: GH₵ {{ number_format($accumulatedLosses, 2) }}
            • Recovered from debt payments: <span class="font-semibold text-green-600">GH₵ {{ number_format($debtRecovered, 2) }}</span>
        </p>
    @endif
</div>

            {{-- Payment Method Breakdown --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">Payment Method Breakdown</h3>
                <div class="space-y-4">
                    @foreach ($paymentMethodDistribution as $method)
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-sm font-medium text-gray-700">{{ $method['method'] }}</span>
                            <span class="text-sm font-semibold text-gray-900">GH₵ {{ number_format($method['amount'], 2) }}</span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2">
                            <div class="bg-blue-600 h-2 rounded-full transition-all duration-300" 
                                 style="width: {{ $method['percentage'] }}%"></div>
                        </div>
                        <p class="text-xs text-gray-500 mt-1">{{ $method['percentage'] }}%</p>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Product Performance Section --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            {{-- Top Selling Products --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">Top Selling Products</h3>
                <div class="space-y-3">
                    @forelse(array_slice($topSellingProducts, 0, 8) as $i => $p)
                    <div class="flex items-center gap-3 p-3 bg-gray-50 rounded-lg hover:bg-gray-100 transition-colors">
                        <div class="flex-shrink-0 w-8 h-8 bg-blue-600 text-white rounded-full flex items-center justify-center font-semibold text-sm">
                            {{ $i + 1 }}
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium uppercase text-gray-900 truncate">{{ $p['product_name'] }}</p>
                            <p class="text-sm text-gray-500 ">{{ $p['category'] }}</p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm font-semibold text-gray-900">{{ number_format($p['units_sold']) }} units</p>
                            <p class="text-xs text-gray-600">GH₵ {{ number_format($p['revenue'], 0) }}</p>
                        </div>
                    </div>
                    @empty
                    <p class="text-sm text-gray-500 text-center py-8">No sales data</p>
                    @endforelse
                </div>
            </div>

            {{-- Most Profitable Products --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">Most Profitable Products</h3>
                <div class="space-y-3">
                    @forelse(array_slice($mostProfitableProducts, 0, 8) as $i => $p)
                    <div class="flex items-center gap-3 p-3 bg-gray-50 rounded-lg hover:bg-gray-100 transition-colors">
                        <div class="flex-shrink-0 w-8 h-8 bg-green-600 text-white rounded-full flex items-center justify-center font-semibold text-sm">
                            {{ $i + 1 }}
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-base font-medium text-gray-900 uppercase truncate">{{ $p['product_name'] }}</p>
                            <p class="text-sm text-amber-500 italic">{{ number_format($p['units_sold']) }} units</p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm font-semibold text-green-600">GH₵ {{ number_format($p['total_profit'], 2) }}</p>
                        </div>
                    </div>
                    @empty
                    <p class="text-sm text-gray-500 text-center py-8">No data</p>
                    @endforelse
                </div>
            </div>

            {{-- Highest Loss Products --}}
            {{-- Least Performing Products --}}
<div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
    <h3 class="text-lg font-semibold text-gray-900 mb-4">Least Performing Products</h3>
    <div class="space-y-3">
        @forelse(array_slice($leastPerformingProducts, 0, 8) as $i => $p)
        <div class="flex items-center gap-3 p-3 bg-gray-50 rounded-lg hover:bg-gray-100 transition-colors">
            <div class="flex-shrink-0 w-8 h-8 bg-orange-600 text-white rounded-full flex items-center justify-center font-semibold text-sm">
                {{ $i + 1 }}
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-base font-medium text-gray-900 uppercase truncate">{{ $p['product_name'] }}</p>
                <p class="text-xs italic capitalize text-green-500">{{ $p['category'] }} • <span class="text-sm text-amber-500">{{ number_format($p['units_sold']) }} units</span></p>
            </div>
            <div class="text-right">
                <p class="text-sm font-semibold text-orange-600">GH₵ {{ number_format($p['revenue'], 2) }}</p>
                <p class="text-xs text-gray-600">{{ number_format($p['profit_margin'], 1) }}% margin</p>
            </div>
        </div>
        @empty
        <p class="text-sm text-gray-500 text-center py-8">No data available</p>
        @endforelse
    </div>
</div>
        </div>

        {{-- Food sold by product + how often foodstuff is bought --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {{-- Food sold, dish by dish --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6" data-testid="food-sold-by-product">
                <div class="flex items-end justify-between gap-2 mb-3">
                    <div>
                        <h3 class="text-lg font-semibold text-gray-900">Food Sold by Product</h3>
                        <p class="text-sm text-gray-500">Each dish sold in this period, and how many.</p>
                    </div>
                    <div class="text-right">
                        <span class="block text-sm font-semibold text-gray-700">{{ number_format($foodProductsSoldTotal) }} sold</span>
                        <span class="block text-xs text-gray-600" data-testid="food-sold-breakdown">In-person {{ number_format($foodProductsSoldInPerson) }} &middot; Online {{ number_format($foodProductsSoldOnline) }}</span>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Product</th>
                                <th class="px-3 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Qty sold</th>
                                <th class="px-3 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Revenue</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($foodProductSales as $row)
                                <tr>
                                    <td class="px-3 py-2 text-sm font-medium text-gray-900">{{ $row['name'] }}</td>
                                    <td class="px-3 py-2 text-sm text-right font-semibold">{{ number_format($row['quantity']) }}</td>
                                    <td class="px-3 py-2 text-sm text-right text-gray-700">GH₵ {{ number_format($row['revenue'], 2) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="px-3 py-6 text-center text-sm text-gray-500">No food sold in this period.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Foodstuff purchase frequency (compact) --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4" data-testid="foodstuff-frequency">
                <div class="flex items-end justify-between gap-2 mb-2">
                    <div>
                        <h3 class="text-base font-semibold text-gray-900">Foodstuff Purchase Frequency</h3>
                        <p class="text-xs text-gray-500">How often each item was bought in this period.</p>
                    </div>
                    <span class="text-xs font-semibold text-red-700">{{ $foodstuffFrequency['total_purchases'] ?? 0 }} {{ \Illuminate\Support\Str::plural('buy', $foodstuffFrequency['total_purchases'] ?? 0) }}</span>
                </div>
                <div class="overflow-y-auto max-h-64">
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-50 sticky top-0">
                            <tr>
                                <th class="px-2 py-1.5 text-left text-[11px] font-semibold text-gray-500 uppercase">Item</th>
                                <th class="px-2 py-1.5 text-right text-[11px] font-semibold text-gray-500 uppercase">Bought</th>
                                <th class="px-2 py-1.5 text-right text-[11px] font-semibold text-gray-500 uppercase">Spent</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse (array_slice($foodstuffFrequency['rows'] ?? [], 0, 20) as $row)
                                <tr class="{{ $row['purchases'] === 0 ? 'text-gray-400' : '' }}">
                                    <td class="px-2 py-1.5 text-sm {{ $row['purchases'] === 0 ? 'text-gray-400' : 'text-gray-900' }}">
                                        {{ $row['name'] }}
                                        @if(! $row['is_active'])<span class="text-[10px] text-gray-400">(off)</span>@endif
                                    </td>
                                    <td class="px-2 py-1.5 text-sm text-right">{{ $row['purchases'] }}</td>
                                    <td class="px-2 py-1.5 text-sm text-right">{{ number_format($row['spent'], 2) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="px-2 py-4 text-center text-sm text-gray-500">No foodstuff on the list yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Inventory & Categories Section --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {{-- Inventory Overview --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">Inventory Overview</h3>
                <div class="grid grid-cols-2 gap-4">
                    <div class="p-4 bg-blue-50 rounded-lg">
                        <p class="text-2xl font-bold text-blue-600">GH₵ {{ number_format($totalInventoryValue, 0) }}</p>
                        <p class="text-sm text-gray-600 mt-1">Current Value</p>
                    </div>
                    <div class="p-4 bg-yellow-50 rounded-lg">
                        <p class="text-2xl font-bold text-yellow-600">{{ $lowStockProducts }}</p>
                        <p class="text-sm text-gray-600 mt-1">Low Stock</p>
                    </div>
                    <div class="p-4 bg-red-50 rounded-lg">
                        <p class="text-2xl font-bold text-red-600">{{ $outOfStockProducts }}</p>
                        <p class="text-sm text-gray-600 mt-1">Out of Stock</p>
                    </div>
                    <div class="p-4 bg-green-50 rounded-lg">
                        <p class="text-2xl font-bold text-green-600">{{ number_format($inventoryTurnoverRate, 2) }}x</p>
                        <p class="text-sm text-gray-600 mt-1">Inventory Turnover</p>
                    </div>
                </div>
            </div>

            {{-- Top Categories --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">Top Categories</h3>
                <div class="space-y-3">
                    @forelse(array_slice($categoryPerformance, 0, 6) as $cat)
                    <div class="p-3 bg-gray-50 rounded-lg hover:bg-gray-100 transition-colors">
                        <div class="flex items-center justify-between mb-2">
                            <p class="text-sm font-medium text-gray-900 capitalize">{{ $cat['category_name'] }}</p>
                            <p class="text-sm font-semibold text-gray-900">GH₵ {{ number_format($cat['revenue'], 0) }}</p>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2 mt-2">
                            <div class="bg-gradient-to-r from-blue-500 to-purple-600 h-2 rounded-full transition-all duration-300" 
                                 style="width: {{ $topCategory && $topCategory['revenue'] > 0 ? ($cat['revenue'] / $topCategory['revenue']) * 100 : 0 }}%"></div>
                        </div>
                        <div class="flex items-center justify-between text-xs text-gray-500 mt-1">
                            <span>{{ number_format($cat['units_sold']) }} units</span>
                            <span>{{ number_format($cat['profit_margin'], 1) }}% margin</span>
                        </div>
                    </div>
                    @empty
                    <p class="text-sm text-gray-500 text-center py-8">No category data available</p>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- Supplier spend --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-2 mb-4">
                <div>
                    <h3 class="text-lg font-semibold text-gray-900">Supplier Spend</h3>
                    <p class="text-sm text-gray-500">Stock purchases by supplier in this period.</p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Supplier</th>
                            <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Spend</th>
                            <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Purchases</th>
                            <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Units</th>
                            <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Share</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @forelse (array_slice($supplierSpend, 0, 10) as $supplier)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2 text-sm text-gray-900">{{ $supplier['name'] }}</td>
                            <td class="px-4 py-2 text-sm text-gray-900 text-right">GH₵ {{ number_format($supplier['total_cost'], 2) }}</td>
                            <td class="px-4 py-2 text-sm text-gray-600 text-right">{{ $supplier['purchases'] }}</td>
                            <td class="px-4 py-2 text-sm text-gray-600 text-right">{{ number_format($supplier['units']) }}</td>
                            <td class="px-4 py-2 text-right">
                                <span class="text-sm text-gray-600">{{ $supplier['share'] }}%</span>
                                <div class="w-20 inline-block bg-gray-200 rounded-full h-1.5 ml-2 align-middle">
                                    <div class="bg-indigo-500 h-1.5 rounded-full" style="width: {{ min(100, $supplier['share']) }}%"></div>
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-sm text-gray-500">No supplier spend recorded in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Staff performance (from orders) --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6" data-testid="staff-performance">
            <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-2 mb-4">
                <div>
                    <h3 class="text-lg font-semibold text-gray-900">Staff Performance</h3>
                    <p class="text-sm text-gray-500">Orders taken by each waiter in this period. Cancelled orders are not counted as sales.</p>
                </div>
                @if (! empty($staffTotals) && $staffTotals['orders'] > 0)
                    <p class="text-sm text-gray-600">{{ number_format($staffTotals['orders']) }} orders · GH₵ {{ number_format($staffTotals['revenue'], 2) }}</p>
                @endif
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs uppercase text-gray-500 border-b">
                            <th class="py-2 pr-3 font-semibold">Waiter</th>
                            <th class="py-2 pr-3 font-semibold text-right">Orders</th>
                            <th class="py-2 pr-3 font-semibold text-right hidden sm:table-cell">Items</th>
                            <th class="py-2 pr-3 font-semibold text-right">Sales</th>
                            <th class="py-2 pr-3 font-semibold text-right hidden md:table-cell">Avg order</th>
                            <th class="py-2 pr-3 font-semibold text-right hidden lg:table-cell">Cancelled</th>
                            <th class="py-2 pr-3 font-semibold text-right hidden md:table-cell">Unpaid</th>
                            <th class="py-2 font-semibold text-right hidden lg:table-cell">Ready to served</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($waiterPerformance as $waiter)
                            <tr wire:key="waiter-{{ $waiter['user_id'] ?? 'x' }}-{{ $loop->index }}">
                                <td class="py-2 pr-3">
                                    <p class="font-semibold text-gray-900">{{ $waiter['name'] }}</p>
                                    <div class="w-24 bg-gray-200 rounded-full h-1.5 mt-1"><div class="bg-blue-600 h-1.5 rounded-full" style="width: {{ $waiter['share'] }}%"></div></div>
                                </td>
                                <td class="py-2 pr-3 text-right">{{ number_format($waiter['orders']) }}</td>
                                <td class="py-2 pr-3 text-right hidden sm:table-cell">{{ number_format($waiter['items']) }}</td>
                                <td class="py-2 pr-3 text-right font-semibold">GH₵ {{ number_format($waiter['revenue'], 2) }}<span class="block text-xs font-normal text-gray-400">{{ $waiter['share'] }}%</span></td>
                                <td class="py-2 pr-3 text-right hidden md:table-cell">GH₵ {{ number_format($waiter['average_order'], 2) }}</td>
                                <td class="py-2 pr-3 text-right hidden lg:table-cell {{ $waiter['cancelled'] > 0 ? 'text-red-600' : 'text-gray-500' }}">{{ $waiter['cancelled'] }}</td>
                                <td class="py-2 pr-3 text-right hidden md:table-cell {{ $waiter['outstanding'] > 0 ? 'text-yellow-700' : 'text-gray-500' }}">GH₵ {{ number_format($waiter['outstanding'], 2) }}</td>
                                <td class="py-2 text-right hidden lg:table-cell">{{ $waiter['serve_minutes'] === null ? '—' : number_format($waiter['serve_minutes'], 1).' min' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="py-8 text-center text-gray-500">No orders in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if (! empty($barPerformance))
                <h4 class="mt-6 mb-2 text-sm font-semibold text-gray-900">Preparing orders (bar and kitchen)</h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3" data-testid="bar-performance">
                    @foreach ($barPerformance as $bar)
                        <div class="p-3 bg-gray-50 rounded-lg" wire:key="bar-{{ $bar['user_id'] }}">
                            <p class="font-semibold text-gray-900">{{ $bar['name'] }}</p>
                            <p class="text-sm text-gray-600">{{ number_format($bar['orders']) }} {{ $bar['orders'] === 1 ? 'order' : 'orders' }} prepared · {{ number_format($bar['prep_minutes'], 1) }} min average wait</p>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Customer performance (from orders) --}}
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6" data-testid="customer-performance">
            <div class="mb-4">
                <h3 class="text-lg font-semibold text-gray-900">Customer Performance</h3>
                <p class="text-sm text-gray-500">Customers are matched by phone number across all their orders in this period.</p>
            </div>

            @if (! empty($customerSummary))
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5">
                    <div class="p-4 bg-blue-50 rounded-lg"><p class="text-2xl font-bold text-blue-600">{{ number_format($customerSummary['customers']) }}</p><p class="text-sm text-gray-600 mt-1">Customers</p></div>
                    <div class="p-4 bg-green-50 rounded-lg"><p class="text-2xl font-bold text-green-600">{{ $customerSummary['repeat_rate'] }}%</p><p class="text-sm text-gray-600 mt-1">Came back ({{ number_format($customerSummary['repeat']) }} with 2+ orders)</p></div>
                    <div class="p-4 bg-purple-50 rounded-lg"><p class="text-2xl font-bold text-purple-600">GH₵ {{ number_format($customerSummary['average_spend'], 2) }}</p><p class="text-sm text-gray-600 mt-1">Average spend each</p></div>
                    <div class="p-4 bg-yellow-50 rounded-lg"><p class="text-2xl font-bold text-yellow-600">GH₵ {{ number_format($customerSummary['outstanding'], 2) }}</p><p class="text-sm text-gray-600 mt-1">Still unpaid</p></div>
                </div>
            @endif

            <div class="flex gap-2 mb-3">
                <button wire:click="$set('customerView', 'spent')" class="px-3 py-1.5 rounded-lg text-sm font-medium {{ $customerView === 'spent' ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">Top spenders</button>
                <button wire:click="$set('customerView', 'visits')" class="px-3 py-1.5 rounded-lg text-sm font-medium {{ $customerView === 'visits' ? 'bg-blue-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">Most frequent</button>
            </div>

            @php $customerRows = $customerView === 'visits' ? $mostFrequentCustomers : $topSpenders; @endphp
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-xs uppercase text-gray-500 border-b">
                            <th class="py-2 pr-3 font-semibold">Customer</th>
                            <th class="py-2 pr-3 font-semibold text-right">Orders</th>
                            <th class="py-2 pr-3 font-semibold text-right hidden sm:table-cell">Items</th>
                            <th class="py-2 pr-3 font-semibold text-right">Spent</th>
                            <th class="py-2 pr-3 font-semibold text-right hidden md:table-cell">Avg order</th>
                            <th class="py-2 pr-3 font-semibold text-right hidden md:table-cell">Unpaid</th>
                            <th class="py-2 font-semibold text-right hidden sm:table-cell">Last visit</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($customerRows as $customer)
                            <tr wire:key="customer-{{ $customerView }}-{{ $customer['phone'] }}">
                                <td class="py-2 pr-3"><p class="font-semibold text-gray-900">{{ $customer['name'] }}</p><p class="text-xs text-gray-500">{{ $customer['phone'] }}</p></td>
                                <td class="py-2 pr-3 text-right">{{ number_format($customer['orders']) }}</td>
                                <td class="py-2 pr-3 text-right hidden sm:table-cell">{{ number_format($customer['items']) }}</td>
                                <td class="py-2 pr-3 text-right font-semibold">GH₵ {{ number_format($customer['spent'], 2) }}</td>
                                <td class="py-2 pr-3 text-right hidden md:table-cell">GH₵ {{ number_format($customer['average_order'], 2) }}</td>
                                <td class="py-2 pr-3 text-right hidden md:table-cell {{ $customer['outstanding'] > 0 ? 'text-yellow-700' : 'text-gray-500' }}">GH₵ {{ number_format($customer['outstanding'], 2) }}</td>
                                <td class="py-2 text-right hidden sm:table-cell">{{ \Carbon\Carbon::parse($customer['last_visit'])->format('j M') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="py-8 text-center text-gray-500">No customers in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @endif
    </div>


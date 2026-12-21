<div class="space-y-6">
    {{-- Flash Messages --}}
    @if (session()->has('success'))
        <div class="bg-green-50 border border-green-200 rounded-lg p-4 mb-4">
            <div class="flex">
                <div class="flex-shrink-0">
                    <svg class="h-5 w-5 text-green-400" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd"
                            d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                            clip-rule="evenodd" />
                    </svg>
                </div>
                <div class="ml-3">
                    <p class="text-sm font-medium text-green-800">{{ session('success') }}</p>
                </div>
            </div>
        </div>
    @endif

    {{-- Header --}}
    <div class="bg-white rounded-lg border border-gray-200 p-6">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between space-y-4 md:space-y-0">
            <div>
                <h2 class="text-xl font-semibold text-gray-900">Daily Inventory</h2>
                <p class="text-sm text-gray-600 mt-1">Record daily sales and inventory counts</p>
            </div>

            <div class="flex items-center space-x-3">
                {{-- Date selector (binds to selectedDate if you want to query historical days later) --}}
                <input type="date" wire:model="selectedDate"
                    class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-blue-500 focus:border-transparent" />
                <button wire:click="openTakeInventoryModal"
                    class="bg-blue-600 text-white px-6 py-2 rounded-lg transition-colors flex items-center space-x-2 hover:bg-blue-700">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path>
                    </svg>
                    <span>Take Inventory</span>
                </button>
            </div>
        </div>
    </div>

    {{-- Daily Sales Records Table --}}
    <div class="bg-white rounded-lg border border-gray-200 overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200">
            <h3 class="text-lg font-semibold text-gray-900">Daily Sales Records</h3>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Cash
                            Sales</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Mobile Money</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Hubtel</th>
                            @haspermission('modify','inventory')
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Difference</th>
                            @endhaspermission
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            On the House</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Food</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Snooker</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Drink
                            Sales</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Items
                            Sold</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            Actions</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @if (count($dailySalesRecords) > 0)
                        @foreach ($dailySalesRecords as $record)
                            <tr class="hover:bg-gray-50">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center">
                                        <svg class="w-4 h-4 text-gray-400 mr-2" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z">
                                            </path>
                                        </svg>
                                        <div>
                                            <div class="text-sm font-medium text-gray-900">
                                                {{ \Carbon\Carbon::parse($record->date)->format('M j, Y') }}
                                            </div>
                                            <div class="text-xs text-gray-500">
                                                {{ \Carbon\Carbon::parse($record->date)->format('l') }}
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-medium text-green-600">
                                        GH₵ {{ number_format($record->total_cash, 2) }}
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-medium text-blue-600">
                                        GH₵ {{ number_format($record->total_momo, 2) }}
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-medium text-purple-600">
                                        GH₵ {{ number_format($record->total_hubtel, 2) }}
                                    </div>
                                </td>
                                
                            @haspermission('modify','inventory')
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-medium text-blue-600">
                                        GH₵ {{ number_format(\App\Support\DailyDifference::difference($record), 2) }}
                                        {{-- GH₵ {{ number_format($record->total_momo + $record->total_cash+$record->total_hubtel-($record->drinks_total+$record->food_total+$record->snooker)+$record->on_the_house, 2) }} --}}
                                    </div>
                                </td>
                                @endhaspermission
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm font-medium text-blue-600">
                                            GH₵ {{ number_format($record->on_the_house, 2) }}
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm font-medium text-blue-600">
                                            GH₵ {{ number_format($record->food_total, 2) }}
                                        </div>
                                        <div class="text-xs text-gray-500" data-testid="food-list-breakdown">
                                            In-person {{ number_format($record->food_in_person, 2) }} &middot; Online {{ number_format($record->food_online, 2) }}
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm font-medium text-blue-600" data-testid="snooker-list-inputted">
                                            GH₵ {{ number_format($record->snooker, 2) }}
                                        </div>
                                        @if (auth()->user()?->isAdmin())
                                            @if ($record->board_amount === null)
                                                <div class="text-xs text-gray-500" data-testid="snooker-list-board">Board not counted</div>
                                            @else
                                                <div class="text-xs text-gray-600" data-testid="snooker-list-board">Expected GH₵ {{ number_format($record->board_amount, 2) }}</div>
                                                <div class="text-xs font-semibold text-red-600" data-testid="snooker-list-difference">Difference GH₵ {{ number_format((float) $record->snooker - $record->board_amount, 2) }}</div>
                                            @endif
                                        @endif
                                    </td>

                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-bold text-gray-900">
                                        GH₵ {{ number_format($record->drinks_total, 2) }}
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm text-gray-900">
                                        {{ number_format($record->total_products) }}
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                    <div class="flex items-center space-x-3">
                                        @haspermission('view', 'inventory')
                                            <button wire:click="openDetailsModal({{ $record->first_id }})"
                                                class="text-blue-600 cursor-pointer hover:text-blue-900 flex items-center space-x-1">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z">
                                                    </path>
                                                </svg>
                                                <span>View</span>
                                            </button>
                                        @endhaspermission
                                        @haspermission('modify', 'inventory')
                                            <button wire:click="openEditModal({{ $record->first_id }})"
                                                class="text-amber-600 flex items-center space-x-1 cursor-pointer hover:text-amber-900">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                    viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z">
                                                    </path>
                                                </svg>
                                                <span>Edit</span>
                                            </button>
                                        @endhaspermission
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    @else
                        <tr>
                            <td colspan="7" class="px-6 py-4 text-center text-gray-500">No sales records found</td>
                        </tr>
                    @endif
                </tbody>

            </table>
        </div>
                <div class="px-6 py-4 border-t border-gray-200">
            {{ $dailySalesRecords->links() }}
        </div>
    </div>

    {{-- Take Inventory Modal --}}
    @if ($showTakeInventoryModal)
        <div class="fixed inset-0 bg-black/50 bg-opacity-50 flex items-center justify-center z-50">
            <div class="bg-white rounded-lg p-6 w-full max-w-5xl mx-4 max-h-[90vh] overflow-y-auto">
                <div class="flex justify-between w-full items-center mb-6">
                    <h3 class="text-lg font-semibold text-gray-900">
                        @if ($isEditing)
                            Edit Inventory -
                            {{ \Carbon\Carbon::parse($editingOriginalRecord['date'])->format('M j, Y') }}
                            @if (Auth::user())
                                {{-- @if (auth()->user()->role !== 'admin') --}}
                                <span class="text-sm font-normal text-amber-600">(Stock counts only)</span>
                            @endif
                        @else
                            Take Inventory
                        @endif
                    </h3>
                    <div class="flex items-center justify-between gap-10">
                        @if (!$isEditing)
                            {{-- Sales Date Selector (only show when creating new record) --}}
                            <div class="mt-4 bg-blue-50 border border-blue-200 rounded-lg p-4">
                                <input type="date" wire:model.live="salesDate" max="{{ now()->format('Y-m-d') }}"
                                    class="" />
                            </div>
                        @else
                            <div class="mt-4 bg-amber-50 border border-amber-200 rounded-lg p-4">
                                <label class="text-xs text-amber-700 font-medium mb-1 block">Edit Sales Date:</label>
                                <input type="date" wire:model.live="salesDate" max="{{ now()->format('Y-m-d') }}"
                                    class="border-amber-300 focus:ring-amber-500 focus:border-amber-500 rounded-md text-sm" />
                                <p class="text-xs text-amber-600 mt-1">⚠️ Changing the date will update this record's
                                    date</p>
                            </div>
                        @endif
                        <button wire:click="closeTakeInventoryModal" class="text-gray-400 hover:text-gray-600">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M6 18L18 6M6 6l12 12"></path>
                            </svg>
                        </button>
                    </div>

                </div>
                            @if ($dateError)
                <div class="mb-4 bg-red-50 border border-red-200 rounded-lg p-4">
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <svg class="h-5 w-5 text-red-400" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                            </svg>
                        </div>
                        <div class="ml-3">
                            <p class="text-sm font-medium text-red-800">{{ $dateError }}</p>
                        </div>
                    </div>
                </div>
            @endif
                {{-- Stepper --}}
                <div class="mb-8">
                    <div class="flex items-center justify-between">
                        @php
                            $steps = [
                                ['number' => 1, 'title' => 'Money Collection', 'icon' => 'dollar'],
                ['number' => 2, 'title' => 'Stock Count', 'icon' => 'package'],
                            ];
                        @endphp
@foreach ($steps as $index => $step)
            <div class="flex items-center flex-1">
                <div class="flex items-center justify-center w-10 h-10 rounded-full border-2 
                    {{ $currentStep > $step['number'] ? 'bg-green-600 border-green-600 text-white' : 
                    ($currentStep == $step['number'] ? 'bg-blue-600 border-blue-600 text-white' : 
                    'border-gray-300 text-gray-400') }}">
                    @if ($currentStep > $step['number'])
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                        </svg>
                    @else
                        @if ($step['icon'] == 'dollar')
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"></path>
                            </svg>
                        @else
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path>
                            </svg>
                        @endif
                    @endif
                </div>
                <div class="ml-3">
                    <p class="text-sm font-medium {{ $currentStep == $step['number'] ? 'text-blue-600' : 
                       ($currentStep > $step['number'] ? 'text-green-600' : 'text-gray-400') }}">
                        {{ $step['title'] }}
                    </p>
                </div>
                @if ($index < count($steps) - 1)
                    <div class="flex-1 h-0.5 mx-4 {{ $currentStep > $step['number'] ? 'bg-green-600' : 'bg-gray-300' }}"></div>
                @endif
            </div>
        @endforeach
                    </div>
                </div>

{{-- Step Content --}}
<div class="mb-8">
    @if ($currentStep == 1)
        <div wire:key="money-step" class="space-y-6">
            <div class="text-center mb-6">
                {{-- <svg class="w-12 h-12 text-green-600 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"></path>
                </svg> --}}

                <svg xmlns="http://www.w3.org/2000/svg" class="w-12 h-12 text-green-600 mx-auto mb-2" viewBox="0 0 100 100" width="100" height="100">
                <!-- Vertical stroke -->
                <line x1="50" y1="15" x2="50" y2="85" stroke="currentColor" stroke-width="8" />

                <!-- Curved "c" -->
                <path
                    d="M65 30
                    C55 20, 30 25, 30 50
                    C30 75, 55 80, 65 70"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="8"
                    stroke-linecap="round"
                />
                </svg>
                <h3 class="text-lg font-semibold text-gray-900">Money Collection</h3>
                <p class="text-sm text-gray-600">Enter all payment amounts collected today</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                {{-- Cash Amount --}}
                <div>
                    <label class="block text-base font-medium text-gray-700 mb-2">
                        <span class="flex items-center">
                            {{-- <svg class="w-4 h-4 mr-1 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"></path>
                            </svg> --}}
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 mr-1 text-green-600" viewBox="0 0 100 100" width="100" height="100">
                            <!-- Vertical stroke -->
                            <line x1="50" y1="15" x2="50" y2="85" stroke="currentColor" stroke-width="8" />

                            <!-- Curved "c" -->
                            <path
                                d="M65 30
                                C55 20, 30 25, 30 50
                                C30 75, 55 80, 65 70"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="8"
                                stroke-linecap="round"
                            />
</svg>

                            Cash Amount (GH₵)
                        </span>
                    </label>
                    <input type="text" pattern="[0-9]*" oninput="this.value = this.value.replace(/[^0-9]/g, '');"
                        wire:model.defer="cashAmount" placeholder="0.00"
                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent" />
                    @error('cashAmount') <span class="text-red-500 text-sm">{{ $message }}</span> @enderror
                </div>

                {{-- Mobile Money --}}
                <div>
                    <label class="block text-base font-medium text-gray-700 mb-2">
                        <span class="flex items-center">
                            <svg class="w-5 h-5 mr-1 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"></path>
                            </svg>
                            Mobile Money (GH₵)
                        </span>
                    </label>
                    <input type="text" pattern="[0-9]*" oninput="this.value = this.value.replace(/[^0-9]/g, '');"
                        wire:model.defer="momoAmount" placeholder="0.00"
                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent" />
                    @error('momoAmount') <span class="text-red-500 text-sm">{{ $message }}</span> @enderror
                </div>

                {{-- Hubtel --}}
                <div>
                    <label class="block text-base font-medium text-gray-700 mb-2">
                        <span class="flex items-center">
                            <svg class="w-5 h-5 mr-1 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M3 10h18M7 15h1m4 0h1m-7 4h12a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v11a2 2 0 002 2z"></path>
                            </svg>
                            Hubtel (GH₵)
                        </span>
                    </label>
                    <input type="text" pattern="[0-9]*" oninput="this.value = this.value.replace(/[^0-9]/g, '');"
                        wire:model.defer="hubtelAmount" placeholder="0.00"
                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent" />
                    @error('hubtelAmount') <span class="text-red-500 text-sm">{{ $message }}</span> @enderror
                </div>

                {{-- Online Orders: paid online on the sales date. Worked out automatically, never typed. --}}
                <div>
                    <label class="block text-base font-medium text-gray-700 mb-2">
                        <span class="flex items-center">Online Orders (GH₵)</span>
                    </label>
                    @php $onlineCheck = $this->onlineSummary; @endphp
                    <div class="w-full px-4 py-3 border border-emerald-200 bg-emerald-50 rounded-lg" data-testid="online-revenue">
                        <p class="text-2xl font-bold text-emerald-900">GH₵ {{ number_format($onlineCheck['amount'], 2) }}</p>
                        <p class="text-sm text-emerald-800">From the online orders paid on this day: <strong>{{ $onlineCheck['orders'] }}</strong> {{ $onlineCheck['orders'] === 1 ? 'order' : 'orders' }}. Added automatically when you submit, to the day's revenue. Do not count it in the cash and MoMo you enter.</p>
                    </div>
                </div>

                {{-- Food Total --}}
                <div>
                    <label class="block text-base font-medium text-gray-700 mb-2">
                        <span class="flex items-center">
                            <svg class="w-5 h-5 mr-1 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path d="M12 21a9 9 0 0 0 9-9H3a9 9 0 0 0 9 9Z" />
                                <path d="M7 21h10" />
                            </svg>
                            Food Total (GH₵)
                        </span>
                    </label>
                    {{-- Food is not typed: it is the revenue of the food orders for the sales date --}}
                    @php $foodCheck = $this->foodSummary; @endphp
                    <div class="w-full px-4 py-3 border border-amber-200 bg-amber-50 rounded-lg" data-testid="food-revenue">
                        <p class="text-2xl font-bold text-amber-900">GH₵ {{ number_format($foodCheck['amount'], 2) }}</p>
                        @if ($foodCheck['recorded_earlier'])
                            <p class="text-sm text-amber-800">Recorded earlier, before food orders. It is kept as it was.</p>
                        @else
                            <p class="text-sm font-semibold text-amber-900" data-testid="food-form-breakdown">
                                In-person GH₵ {{ number_format($foodCheck['in_person'], 2) }} ({{ $foodCheck['in_person_orders'] }} {{ $foodCheck['in_person_orders'] === 1 ? 'order' : 'orders' }})
                                &middot; Online GH₵ {{ number_format($foodCheck['online'], 2) }} ({{ $foodCheck['online_orders'] }} {{ $foodCheck['online_orders'] === 1 ? 'order' : 'orders' }})
                            </p>
                            <p class="text-sm text-amber-800">From the food orders: <strong>{{ $foodCheck['orders'] }}</strong> {{ $foodCheck['orders'] === 1 ? 'order' : 'orders' }}, {{ $foodCheck['items'] }} {{ $foodCheck['items'] === 1 ? 'dish' : 'dishes' }}. Added automatically when you submit.</p>
                            @if (! empty($foodCheck['breakdown']))
                                <p class="mt-1 text-xs text-amber-700">{{ collect($foodCheck['breakdown'])->map(fn ($row) => $row['quantity'].'x '.$row['name'])->implode(', ') }}</p>
                            @endif
                        @endif
                        @if ($foodCheck['unfinished'] > 0)
                            <p class="mt-1 text-sm font-semibold text-red-700" data-testid="food-unfinished">{{ $foodCheck['unfinished'] }} {{ $foodCheck['unfinished'] === 1 ? 'food order has' : 'food orders have' }} not been picked up yet. They are counted; check the kitchen.</p>
                        @endif
                    </div>
                </div>

                {{-- On the House --}}
                @haspermission('modify', 'inventory')
                <div class="">
                    <label class="block text-base font-medium text-gray-700 mb-2">
                        <span class="flex items-center">
                            <svg class="w-5 h-5 mr-1 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"></path>
                            </svg>
                            On the House (GH₵)
                        </span>
                    </label>
                    <div class="w-full px-4 py-3 border border-gray-200 bg-gray-50 rounded-lg text-gray-900">
                        GH₵ {{ number_format($this->onTheHouseSummary, 2) }}
                    </div>
                    <p class="mt-1 text-xs text-gray-500">Promo discounts on this day's online orders. Worked out automatically.</p>
                </div>
                @endhaspermission
                {{-- Snooker --}}
                <div class="">
                    <label class="block text-base font-medium text-gray-700 mb-2">
                        <span class="flex items-center">
                            {{-- <svg class="w-4 h-4 mr-1 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"></path>
                            </svg> --}}
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 mr-1 text-red-600" viewBox="0 0 100 100" width="100" height="100">
                            <!-- Outer ball -->
                            <circle cx="50" cy="50" r="48" fill="#000000"/>

                            <!-- Highlight -->
                            <ellipse cx="35" cy="30" rx="10" ry="14" fill="rgba(255,255,255,0.15)"/>

                            <!-- Inner white circle -->
                            <circle cx="50" cy="58" r="18" fill="#ffffff"/>

                            <!-- Number 8 -->
                            <text
                                x="50"
                                y="65"
                                text-anchor="middle"
                                font-size="24"
                                font-weight="bold"
                                fill="#000000"
                                font-family="Arial, Helvetica, sans-serif">
                                8
                            </text>
                            </svg>

                            Snooker (GH₵)
                        </span>
                    </label>
                    {{-- Snooker has no stock and no typed amount: it is the revenue from the coins the bar gave that day --}}
                    @php $snookerCheck = $this->snookerSummary; @endphp
                    <div class="w-full px-4 py-3 border border-green-200 bg-green-50 rounded-lg" data-testid="snooker-revenue">
                        <p class="text-2xl font-bold text-green-900">GH₵ {{ number_format($snookerCheck['amount'], 2) }}</p>
                        @if ($snookerCheck['recorded_earlier'])
                            <p class="text-sm text-green-800">Recorded earlier, before coin requests. It is kept as it was.</p>
                        @else
                            <p class="text-sm text-green-800">From the coin requests: <strong>{{ $snookerCheck['coins'] }}</strong> {{ $snookerCheck['coins'] === 1 ? 'coin' : 'coins' }} given.</p>
                        @endif
                        @if ($snookerCheck['waiting'] > 0)
                            <p class="mt-1 text-sm font-semibold text-amber-700" data-testid="snooker-waiting">{{ $snookerCheck['waiting'] }} {{ $snookerCheck['waiting'] === 1 ? 'coin request is' : 'coin requests are' }} still waiting for the bar and not counted yet.</p>
                        @endif
                        {{-- Two values: the amount from the coin requests above, and (admin only) what the snooker count says.
                             The count is done after inventory is taken, by another attendant, who records the coins left in the board. --}}
                        @if (auth()->user()?->isAdmin() && $snookerCheck['board'])
                            @php $board = $snookerCheck['board']; @endphp
                            <div class="mt-3 border-t border-green-200 pt-3" data-testid="snooker-board-expected">
                                <p class="text-xs font-semibold text-green-700 uppercase tracking-wider">Expected from the snooker count</p>
                                @if ($board['counted'])
                                    <p class="text-2xl font-bold text-green-900">GH₵ {{ number_format($board['amount'], 2) }}</p>
                                    <p class="text-sm text-green-800"><strong>{{ $board['coins'] }}</strong> {{ $board['coins'] === 1 ? 'coin' : 'coins' }} counted in the board at GH₵ {{ number_format($board['price'], 2) }} each, by {{ $board['by'] }}.</p>
                                @else
                                    <p class="text-sm text-green-800">Not counted yet. The snooker count is done after inventory is taken, by another attendant.</p>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @elseif($currentStep == 2)
        {{-- Keep your existing stock count step here (step 6 content) --}}
        {{-- Just change wire:key="stock-step" --}}
        <div wire:key="stock-step" class="space-y-4">
                            <div class="text-center mb-6">
                                <svg class="w-12 h-12 text-orange-600 mx-auto mb-2" fill="none"
                                    stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path>
                                </svg>
                                <h3 class="text-lg font-semibold text-gray-900">Stock Count</h3>
                                <p class="text-sm text-gray-600">Enter the remaining stock for each product</p>
                            </div>

                            <div class="max-h-96 overflow-y-auto">
                                <div class="space-y-4">
                                    @foreach ($products as $product)
                                        @php
                                            // Get product stock data
                                            $stockData = $productStocks[$product->id] ?? null;

                                            if ($isEditing && $stockData) {
                                                // In edit mode, use original opening stock
                                                $displayStock = $stockData['original_opening_stock'] ?? 0;
                                            } else {
                                                // In create mode, use current stock
                                                $currentStock = $product->stocks;
                                                $displayStock = $currentStock->total_units ?? 0;
                                            }

                                            $displayBoxes =
                                                $product->units_per_box > 0
                                                    ? round($displayStock / $product->units_per_box, 1)
                                                    : 0;
                                        @endphp

                                        <div class="border border-gray-200 rounded-lg p-4">
                                            <div class="flex items-center justify-between mb-3">
                                                <div>
                                                    <h4 class="font-medium uppercase text-gray-900">
                                                        {{ $product->name }}</h4>
                                                </div>
                                                <div class="text-right text-sm text-gray-600">
                                                    @if ($isEditing)
                                                        <div>Opening Stock: {{ $displayStock }} units</div>
                                                        <div>Boxes: {{ $displayBoxes }}</div>
                                                    @else
                                                        <div>Current: {{ $displayStock }} units</div>
                                                        <div>Boxes: {{ $displayBoxes }}</div>
                                                    @endif
                                                </div>
                                            </div>
                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                                <div>
                                                    <label class="block text-xs font-medium text-gray-700 mb-1">
                                                        Closing Units
                                                        @if ($isEditing && $stockData)
                                                            @php
                                                                $originalProduct = collect(
                                                                    $editingOriginalRecord['products'] ?? [],
                                                                )->firstWhere('product_name', $product->name);

                                                                $originalClosingUnits = $originalProduct
                                                                    ? $originalProduct->closing_stock
                                                                    : null;
                                                            @endphp
                                                            @if ($originalClosingUnits !== null)
                                                                <span class="text-xs text-blue-600 font-normal">(was:
                                                                    {{ number_format($originalClosingUnits, 0) }})</span>
                                                            @endif
                                                        @endif
                                                    </label>
                                                    <input type="text" pattern="[0-9]*" required
                                                        oninput="this.value = this.value.replace(/[^0-9]/g, '');"
                                                        wire:model="productStocks.{{ $product->id }}.closing_units"
                                                        placeholder="0"
                                                        class="w-full px-3 py-2 text-sm border {{ isset($stockErrors[$product->id]) ? 'border-red-500' : 'border-gray-300' }} rounded-md focus:ring-2 focus:ring-blue-500 focus:border-transparent" />
                                                    @if (isset($stockErrors[$product->id]))
                                                        <p class="mt-1 text-xs text-red-600">
                                                            {{ $stockErrors[$product->id] }}</p>
                                                    @endif
                                                </div>
                                                <div>
                                                    <label
                                                        class="block text-xs font-medium text-gray-700 mb-1">Expected
                                                        Revenue</label>
                                                    <div
                                                        class="w-full px-3 py-2 text-sm bg-green-50 border border-green-200 rounded-md text-green-700 font-medium">
                                                        GH₵
                                                        {{ number_format($this->calculateExpectedRevenue($product->id), 2) }}
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
    @endif
</div>

                {{-- Modal Footer --}}
{{-- Navigation Buttons --}}
<div class="flex justify-between pt-6 border-t border-gray-200">
    @if ($currentStep > 1)
        <button wire:click="previousStep" 
            class="px-6 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
            Previous
        </button>
    @else
        <div></div>
    @endif

    @if ($currentStep < 2)
        <button wire:click="nextStep" 
            class="bg-blue-600 text-white px-6 py-2 rounded-lg hover:bg-blue-700 transition-colors">
            Next
        </button>
    @else
        @if ($isEditing)
            <button wire:click="updateInventory" 
                class="bg-amber-600 text-white px-6 py-2 rounded-lg hover:bg-amber-700 transition-colors">
                Update Inventory
            </button>
        @else
            <button wire:click="submitInventory" 
                class="bg-green-600 text-white px-6 py-2 rounded-lg hover:bg-green-700 transition-colors">
                Submit Inventory
            </button>
        @endif
    @endif
</div>
            </div>
        </div>
    @endif

    {{-- Details Modal --}}
    {{-- Details Modal (Redesigned) --}}
    @if ($showDetailsModal && $selectedRecord)
        <div class="fixed inset-0 bg-black/50 bg-opacity-50 flex items-center justify-center z-50">
            <div
                class="bg-white rounded-2xl p-6 md:p-8 w-full max-w-6xl mx-4 max-h-[90vh] overflow-y-auto shadow-2xl border border-gray-100">
                {{-- Header --}}
                <div class="flex items-start justify-between mb-6">
                    <div>
                        <h3 class="text-xl md:text-2xl font-semibold text-gray-900 tracking-tight">
                            Sales Details — {{ \Carbon\Carbon::parse($selectedRecord['date'])->format('M j, Y') }}
                        </h3>
                        <p class="text-sm text-gray-500 mt-1">Complete breakdown of daily sales, payments, and stock
                            activity</p>
                    </div>
                    <button wire:click="closeDetailsModal"
                        class="text-gray-400 hover:text-gray-600 transition-colors p-2 rounded-lg hover:bg-gray-100">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>

                @php
                    $sumUnits = collect($selectedRecord['products'] ?? [])->sum('units_sold');
                    $sumBoxes = collect($selectedRecord['products'] ?? [])->sum('boxes_sold');
                    $sumRevenue = collect($selectedRecord['products'] ?? [])->sum('revenue');

                    // The one rule for collected / expected / difference lives in DailyDifference.
                    $collected = \App\Support\DailyDifference::collected($selectedRecord);
                    $money = number_format($collected, 2);
                    $snooker = number_format($selectedRecord['snooker'] ?? 0, 2);
                    $momo = number_format($selectedRecord['total_momo'] ?? 0, 2);
                    $cash = number_format($selectedRecord['total_cash'] ?? 0, 2);
                    $hubtel = number_format($selectedRecord['total_hubtel'] ?? 0, 2);
                    $online = number_format($selectedRecord['total_online'] ?? 0, 2);
                    $foodTotal = number_format($selectedRecord['food_total'] ?? 0, 2);
                    $onTheHouse = number_format($selectedRecord['on_the_house'] ?? 0, 2);

                    $drinkSales = number_format($selectedRecord['drinks_total'] ?? 0, 2);
                    $profit = number_format($selectedRecord['total_profit'] ?? 0, 2);

                    // Expected amount = drink sales + snooker sales + food sales (online and in-person).
                    // On the house (promo discounts) is taken off it.
                    $expectedVal = number_format(\App\Support\DailyDifference::expectedAmount($selectedRecord), 2);
                    $difference = \App\Support\DailyDifference::difference($selectedRecord);
                    $diffFormatted = number_format($difference, 2);

                    // Decide color classes and icons
                    if ($difference > 0) {
                        $iconBg = 'bg-green-100';
                        $iconColor = 'text-green-700';
                        $labelColor = 'text-green-700';
                        $iconPath = 'M13 7h8m0 0v8m0-8l-8 8-4-4-6 6'; // Trending up icon
                    } elseif ($difference < 0) {
                        $iconBg = 'bg-rose-100';
                        $iconColor = 'text-rose-700';
                        $labelColor = 'text-rose-700';
                        $iconPath = 'M13 17h8m0 0V9m0 8l-8-8-4 4-6-6'; // Trending down icon
                    } else {
                        $iconBg = 'bg-purple-100';
                        $iconColor = 'text-purple-700';
                        $labelColor = 'text-purple-700';
                        $iconPath = 'M5 12h14'; // Minus/equal icon
                    }
                @endphp

                {{-- Group 1: Financial Overview --}}
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 mb-6">
                    {{-- Sum Total (Collected) --}}
                    <div class="rounded-xl border border-green-200 bg-gradient-to-b from-green-50 to-white p-5">
                        <div class="flex items-start justify-between">
                            <div>
                                <p class="text-xs font-medium text-green-700 uppercase tracking-wider">Sum Total
                                    Collected</p>
                                <p class="mt-2 text-2xl font-bold text-green-900"> {{ $money }}</p>
                            </div>
                            <div class="shrink-0 rounded-lg bg-green-100 p-2">
                                <svg class="w-6 h-6 text-green-700" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path d="M17 6a8 8 0 1 0 0 12" stroke-linecap="round" stroke-linejoin="round" />
                                    <line x1="12" y1="2" x2="12" y2="22"
                                        stroke-linecap="round" />
                                </svg>
                            </div>
                        </div>

                        <div class="mt-4 grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm">
                            <div class="rounded-lg bg-white border border-green-100 p-3">
                                <p class="text-xs text-gray-500">Momo</p>
                                <p class="font-semibold text-gray-900">{{ $momo }}</p>
                            </div>
                            <div class="rounded-lg bg-white border border-green-100 p-3">
                                <p class="text-xs text-gray-500">Cash</p>
                                <p class="font-semibold text-gray-900">{{ $cash }}</p>
                            </div>
                            <div class="rounded-lg bg-white border border-green-100 p-3">
                                <p class="text-xs text-gray-500">Hubtel</p>
                                <p class="font-semibold text-gray-900">{{ $hubtel }}</p>
                            </div>
                            <div class="rounded-lg bg-white border border-green-100 p-3">
                                <p class="text-xs text-gray-500">Online</p>
                                <p class="font-semibold text-gray-900">{{ $online }}</p>
                            </div>
                        </div>
                    </div>
                    <div class="rounded-xl border border-pink-400 bg-pink-50 p-5">
                        <div class="flex items-start justify-between">
                            <div>
                                <p class="text-xs font-medium text-pink-700 uppercase tracking-wider">Expected Amount
                                </p>
                                <p class="mt-2 text-2xl font-bold text-pink-900">GH₵ {{ $expectedVal }}</p>
                            </div>
                            <div class="shrink-0 rounded-lg bg-pink-100 p-2">
                                <svg class="w-6 h-6 text-pink-600" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7">
                                    </path>
                                </svg>
                            </div>
                        </div>
                        <div class="mt-4 flex items-center w-full gap-3 text-xs text-pink-700">
                            <span class="rounded-full bg-pink-100 px-2 py-0.5 text-pink-600">Drink, snooker and food sales</span>
                        </div>
                        <div class="mt-4 grid grid-cols-1 sm:grid-cols-3 w-full gap-3">
                            <div class="rounded-lg bg-white border border-rose-100 p-4">
                                <p class="text-xs text-gray-500">Drinks</p>
                                <p class="mt-1 text-lg font-semibold text-rose-700">
                                    {{ number_format($selectedRecord['drinks_total'] ?? 0, 2) }}</p>
                            </div>
                            <div class="rounded-lg bg-white border border-rose-100 p-4">
                                <p class="text-xs text-gray-500">Snooker</p>
                                <p class="mt-1 text-lg font-semibold text-rose-700">
                                    {{ number_format($selectedRecord['snooker'] ?? 0, 2) }}</p>
                            </div>
                            <div class="rounded-lg bg-white border border-rose-100 p-4">
                                <p class="text-xs text-gray-500">Food</p>
                                <p class="mt-1 text-lg font-semibold text-rose-700">
                                    {{ number_format($selectedRecord['food_total'] ?? 0, 2) }}</p>
                            </div>
                        </div>
                    </div>

                    {{-- Expected Total --}}
                    <div class="rounded-xl border border-gray-400 bg-gray-50 p-5">
                        <div class="flex items-start justify-between">
                            <div>
                                <p class="text-xs font-medium text-gray-600 uppercase tracking-wider">Drink Sales
                                </p>
                                <p class="mt-2 text-2xl font-bold text-gray-900">GH₵ {{ $drinkSales }}</p>
                            </div>
                            <div class="shrink-0 rounded-lg bg-gray-100 p-2">
                                <svg class="w-6 h-6 text-gray-700" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M9 14l2-2 4 4m0 0l4-4m-4 4V7" />
                                </svg>
                            </div>
                        </div>
                    </div>
                    <div class="rounded-xl border border-slate-400 bg-slate-50 p-5">
                        <div class="flex items-start justify-between">
                            <div>
                                <p class="text-xs font-medium text-slate-600 uppercase tracking-wider">Snooker
                                </p>
                                <p class="mt-2 text-2xl font-bold text-slate-900">GH₵ {{ $snooker }}</p>
                                @if (auth()->user()?->isAdmin())
                                    @php $board = $selectedRecord['snooker_board'] ?? ['counted' => false]; @endphp
                                    @if ($board['counted'])
                                        <p class="mt-1 text-xs text-slate-600" data-testid="snooker-details-inputted">Inputted GH₵ {{ number_format((float) ($selectedRecord['snooker'] ?? 0), 2) }}</p>
                                        <p class="text-xs text-slate-600" data-testid="snooker-details-board">Expected GH₵ {{ number_format($board['amount'], 2) }} ({{ $board['coins'] }} {{ $board['coins'] === 1 ? 'coin' : 'coins' }})</p>
                                        <p class="text-xs font-semibold text-red-600" data-testid="snooker-details-difference">Difference GH₵ {{ number_format((float) ($selectedRecord['snooker'] ?? 0) - $board['amount'], 2) }}</p>
                                    @else
                                        <p class="mt-1 text-xs text-slate-600" data-testid="snooker-details-board">Board not counted yet</p>
                                    @endif
                                @endif
                            </div>
                            <div class="shrink-0 rounded-lg bg-slate-100 p-2">
                                <svg class="w-6 h-6 text-slate-700" viewBox="0 0 24 24" fill="currentColor">
                                <!-- Outer circle (ball) -->
                                <circle cx="12" cy="12" r="10" class="text-slate-700" fill="currentColor"/>
                                
                                <!-- Inner white circle -->
                                <circle cx="12" cy="12" r="5" fill="white"/>
                                
                                <!-- Number 8 -->
                                <text x="12" y="15" text-anchor="middle" font-size="10" font-weight="bold" fill="currentColor">
                                    8
                                </text>
                            </svg>
                            </div>
                        </div>
                    </div>



                    @if ($difference > 0)
                        @haspermission('view', 'logs')
                            <div class="rounded-xl border border-slate-400 bg-slate-50 p-5">
                                <div class="flex items-start justify-between">
                                    <div>
                                        <p class="text-xs font-medium {{ $labelColor }} uppercase tracking-wider">
                                            Difference
                                        </p>
                                        <p class="mt-2 text-2xl font-bold text-slate-900">
                                            GH₵ {{ $diffFormatted }}
                                        </p>
                                    </div>
                                    <div class="shrink-0 rounded-lg {{ $iconBg }} p-2">
                                        <svg class="w-6 h-6 {{ $iconColor }}" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round"
                                                d="{{ $iconPath }}" />
                                        </svg>
                                    </div>
                                </div>
                                <div class="mt-4 rounded-lg border border-slate-100 bg-white p-3 text-sm">
                                    <p class="{{ $labelColor }}">
                                        @if ($difference > 0)
                                            Surplus: Collected more than expected.
                                        @elseif($difference < 0)
                                            Deficit: Collected less than expected.
                                        @else
                                            Perfect match: Collected equals expected.
                                        @endif
                                    </p>
                                </div>
                            </div>
                        @endhaspermission
                    @else
                        <div class="rounded-xl border border-slate-400 bg-slate-50 p-5">
                            <div class="flex items-start justify-between">
                                <div>
                                    <p class="text-xs font-medium {{ $labelColor }} uppercase tracking-wider">
                                        Difference
                                    </p>
                                    <p class="mt-2 text-2xl font-bold text-slate-900">
                                        GH₵ {{ $diffFormatted }}
                                    </p>
                                </div>
                                <div class="shrink-0 rounded-lg {{ $iconBg }} p-2">
                                    <svg class="w-6 h-6 {{ $iconColor }}" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round"
                                            d="{{ $iconPath }}" />
                                    </svg>
                                </div>
                            </div>
                            <div class="mt-4 rounded-lg border border-slate-100 bg-white p-3 text-sm">
                                <p class="{{ $labelColor }}">
                                    @if ($difference > 0)
                                        Surplus: Collected more than expected.
                                    @elseif($difference < 0)
                                        Deficit: Collected less than expected.
                                    @else
                                        Perfect match: Collected equals expected.
                                    @endif
                                </p>
                            </div>
                        </div>
                    @endif



                    @haspermission('view', 'logs')
                        {{-- Profit --}}
                        <div class="rounded-xl border border-amber-400 bg-amber-50 p-5">
                            <div class="flex items-start justify-between">
                                <div>
                                    <p class="text-xs font-medium text-amber-700 uppercase tracking-wider">Total Profit</p>
                                    <p class="mt-2 text-2xl font-bold text-amber-900">GH₵ {{ $profit }}</p>
                                </div>
                                <div class="shrink-0 rounded-lg bg-amber-100 p-2">
                                    <svg class="w-6 h-6 text-amber-700" viewBox="0 0 24 24" fill="none"
                                        stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path d="M17 6a8 8 0 1 0 0 12" stroke-linecap="round" stroke-linejoin="round" />
                                        <line x1="12" y1="2" x2="12" y2="22"
                                            stroke-linecap="round" />
                                    </svg>
                                </div>
                            </div>
                            <div class="mt-4 flex items-center gap-3 text-xs text-amber-700">
                                {{-- <span class="inline-flex items-center ">After
                                adjustments</span> --}}
                            </div>
                        </div>
                    @endhaspermission
                    <div class="rounded-xl border border-teal-400 bg-teal-50 p-5">
                        <div class="flex items-start justify-between">
                            <div>
                                <p class="text-xs font-medium text-teal-700 uppercase tracking-wider">Food Sales</p>
                                <p class="mt-2 text-2xl font-bold text-teal-900">GH₵ {{ $foodTotal }}</p>
                                <p class="mt-1 text-xs text-teal-800" data-testid="food-details-breakdown">
                                    In-person GH₵ {{ number_format($selectedRecord['food_in_person'] ?? 0, 2) }} &middot; Online GH₵ {{ number_format($selectedRecord['food_online'] ?? 0, 2) }}
                                </p>
                            </div>
                            <div class="shrink-0 rounded-lg bg-teal-100 p-2">
                                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                    stroke-linecap="round" stroke-linejoin="round" class="w-6 h-6 text-teal-600 ">
                                    <path d="M12 21a9 9 0 0 0 9-9H3a9 9 0 0 0 9 9Z" />
                                    <path d="M7 21h10" />
                                    <path d="M19.5 12 22 6" />
                                    <path
                                        d="M16.25 3c.27.1.8.53.75 1.36-.06.83-.93 1.2-1 2.02-.05.78.34 1.24.73 1.62" />
                                    <path
                                        d="M11.25 3c.27.1.8.53.74 1.36-.05.83-.93 1.2-.98 2.02-.06.78.33 1.24.72 1.62" />
                                    <path d="M6.25 3c.27.1.8.53.75 1.36-.06.83-.93 1.2-1 2.02-.05.78.34 1.24.74 1.62" />
                                </svg>
                            </div>
                        </div>
                        <div class="mt-4 flex items-center gap-3 text-xs text-teal-700">
                            {{-- <span class="inline-flex items-center ">After
                                adjustments</span> --}}
                            <span class="rounded-full bg-teal-100 px-2 py-0.5 text-teal-600">Total amount sold.</span>
                        </div>
                    </div>
                </div>

                {{-- Group 2: Payment Breakdown & Adjustments --}}
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mb-6">
                    {{-- Payment Breakdown --}}
                    <div class="rounded-xl border border-blue-400 bg-blue-50 p-5">
                        <div class="flex items-center justify-between">
                            <h4 class="text-sm font-semibold text-blue-900">Payment Breakdown</h4>
                            <span class="text-xs text-blue-700 bg-blue-100 px-2 py-1 rounded-full">Channels</span>
                        </div>
                        <div class="mt-4 divide-y divide-blue-100 bg-white rounded-lg border border-blue-100">
                            <div class="flex items-center justify-between p-3">
                                <span class="text-sm text-gray-600">Mobile Money</span>
                                <span class="font-semibold text-gray-900">{{ $momo }}</span>
                            </div>
                            <div class="flex items-center justify-between p-3">
                                <span class="text-sm text-gray-600">Cash</span>
                                <span class="font-semibold text-gray-900">{{ $cash }}</span>
                            </div>
                            <div class="flex items-center justify-between p-3">
                                <span class="text-sm text-gray-600">Hubtel</span>
                                <span class="font-semibold text-gray-900">{{ $hubtel }}</span>
                            </div>
                            <div class="flex items-center justify-between p-3">
                                <span class="text-sm text-gray-600">Online orders</span>
                                <span class="font-semibold text-gray-900" data-testid="details-online">{{ $online }}</span>
                            </div>
                            <div class="flex items-center justify-between p-3 bg-blue-50/50">
                                <span class="text-sm text-blue-700">Total</span>
                                <span class="font-semibold text-blue-900">GH₵ {{ $money }}</span>
                            </div>
                            <div class="flex items-center justify-between p-3 bg-blue-50/50">
                                <span class="text-sm text-red-700">Subtracting Costs Beared by the House</span>
                                <span class="font-semibold text-red-700">GH₵
                                    {{ number_format($selectedRecord['on_the_house'] ?? 0, 2) }}</span>
                            </div>
                            <div class="flex items-center justify-between p-3 bg-blue-50/50">
                                <span class="text-sm text-green-800">Total Collected</span>
                                <span class="font-semibold text-green-800">GH₵
                                    {{ number_format($collected - ($selectedRecord['on_the_house'] ?? 0), 2) }}</span>
                            </div>
                        </div>
                    </div>

                </div>


                {{-- Product Breakdown --}}
                <div class="rounded-xl border border-gray-200 overflow-hidden">
                    <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between bg-gray-50">
                        <h4 class="text-md font-semibold text-gray-900">Product Breakdown</h4>
                        <div class="text-sm text-gray-600">
                            <span class="mr-4">Units: <span
                                    class="font-semibold text-gray-900">{{ number_format($sumUnits) }}</span></span>
                            <span class="mr-4">Boxes: <span
                                    class="font-semibold text-gray-900">{{ number_format($sumBoxes) }}</span></span>
                            <span>Total: <span class="font-semibold text-gray-900">GH₵
                                    {{ number_format($sumRevenue, 2) }}</span></span>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Product</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Category</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Opening</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Closing</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Units Sold</th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                                        Revenue (GH₵)</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white uppercase divide-y divide-gray-100">
                                @forelse($selectedRecord['products'] ?? [] as $sale)
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="text-sm font-medium text-gray-900">{{ $sale->product_name }}
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="text-sm text-gray-700">{{ $sale->category }}</div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            {{ number_format($sale->opening_stock) }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            {{ number_format($sale->closing_stock) }}</td>
                                        {{-- <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            {{ number_format($sale['opening_boxes']) }}</td> --}}
                                        {{-- <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                            {{ number_format($sale['closing_boxes']) }}</td> --}}
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-gray-900">
                                            {{ number_format($sale->units_sold) }}</td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm font-semibold text-gray-900">GH₵
                                            {{ number_format($sale->revenue, 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="px-6 py-6 text-center text-gray-500">No detailed
                                            sales found for this date.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Footer --}}
                <div class="flex justify-end mt-6">
                    <button wire:click="closeDetailsModal"
                        class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-md hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500">
                        Close
                    </button>
                </div>
            </div>
        </div>
    @endif

</div>

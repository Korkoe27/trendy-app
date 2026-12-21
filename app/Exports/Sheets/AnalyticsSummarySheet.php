<?php

namespace App\Exports\Sheets;

use App\Services\SalesChannelStatistics;
use App\Support\DailyDifference;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Illuminate\Support\Facades\DB;

class AnalyticsSummarySheet implements FromCollection, WithHeadings, WithTitle, WithMapping, ShouldAutoSize
{
    private $startDate;
    private $endDate;

    public function __construct($startDate, $endDate)
    {
        $this->startDate = $startDate;
        $this->endDate = $endDate;
    }

    public function collection(): \Illuminate\Support\Collection
    {
        // The food of a day is its in-person orders plus its online orders; the sheet shows the online part beside it.
        $food = app(SalesChannelStatistics::class)->foodDaily($this->startDate, $this->endDate);

        return DB::table('daily_sales_summaries')
            ->whereBetween('sales_date', [$this->startDate, $this->endDate])
            ->select(
                'sales_date',
                DB::raw('SUM(drinks_total) as drink_sales'),
                DB::raw('SUM(total_profit) as gross_profit'),
                DB::raw('SUM(items_sold) as units_sold'),
                DB::raw('SUM(food_total) as food_sales'),
                DB::raw('SUM(snooker) as snooker_sales'),
                DB::raw('SUM(total_cash) as cash'),
                DB::raw('SUM(total_momo) as momo'),
                DB::raw('SUM(total_hubtel) as hubtel'),
                DB::raw('SUM(COALESCE(total_online, 0)) as online'),
                DB::raw('SUM('.DailyDifference::COLLECTED_SQL.') as total_collected'),
                DB::raw('SUM('.DailyDifference::EXPECTED_AMOUNT_SQL.') as expected'),
                DB::raw('SUM(on_the_house) as on_the_house')
            )
            ->groupBy('sales_date')
            ->orderBy('sales_date')
            ->get()
            ->each(fn ($row) => $row->online_food = $food[\Carbon\Carbon::parse($row->sales_date)->toDateString()]['online'] ?? 0.0);
    }

    public function headings(): array
    {
        return [
            'Date', 'Drink Sales (GH₵)', 'Gross Profit (GH₵)', 'Units Sold',
            'Food Sales (GH₵)', 'Online Food (GH₵)', 'Snooker Sales (GH₵)', 'Cash (GH₵)',
            'Momo (GH₵)', 'Hubtel (GH₵)', 'Online (GH₵)', 'Difference (GH₵)', 'On The House (GH₵)',
        ];
    }

    public function map($row): array
    {
        // Collected (cash, momo, hubtel and online) less the expected amount (drinks and snooker), less promo discounts.
        $difference = $row->total_collected - ($row->expected - $row->on_the_house);

        return [
            $row->sales_date,
            number_format($row->drink_sales, 2),
            number_format($row->gross_profit, 2),
            $row->units_sold,
            number_format($row->food_sales, 2),
            number_format($row->online_food, 2),
            number_format($row->snooker_sales, 2),
            number_format($row->cash, 2),
            number_format($row->momo, 2),
            number_format($row->hubtel, 2),
            number_format($row->online, 2),
            number_format($difference, 2),
            number_format($row->on_the_house, 2),
        ];
    }

    public function title(): string
    {
        return 'Analytics';
    }
}

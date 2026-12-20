<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\Report;
use App\Models\User;
use App\Services\ProductMovementReportService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Date;

class ReportController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return Response
     */
    public function index(Request $request)
    {
        abort_if(request()->user()->is('uploader'), 403, 'You don\'t have permission.');

        return view('admin.reports.index', [
            'reports' => Report::latest()->paginate(10),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create()
    {
        abort_if(request()->user()->is('uploader'), 403, 'You don\'t have permission.');
        if (request()->has('code')) {
            $code = ltrim(str_replace('-', '', request('code')), '0');
            if ($order = Order::find($code)) {
                // Only add retail amounts when isOninda() is true
                if (isOninda()) {
                    $retailAmounts = $order->getRetailAmounts();
                    $order->setAttribute('retail_amounts', $retailAmounts);
                }

                // Return JSON response for AJAX requests
                return response()->json($order);
            }

            return response()->json(null, 404);
        }

        return view('admin.reports.scanning');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return Response
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'codes' => ['required'],
            'orders' => ['required'],
            'products' => ['required'],
            'courier' => ['required'],
            'status' => ['required'],
            'total' => ['required'],
        ]);

        Report::create($data);

        return to_route('admin.reports.index')
            ->with('success', 'Report created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Report $report): void
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @return Response
     */
    public function edit(Report $report)
    {
        $codes = explode(',', $report->codes);
        $codes = array_map(trim(...), $codes);
        $codes = array_filter($codes);

        return view('admin.reports.scanning', [
            'orders' => Order::whereIn('id', $codes)->get(),
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @return Response
     */
    public function update(Request $request, Report $report)
    {
        $data = $request->validate([
            'codes' => ['required'],
            'orders' => ['required'],
            'products' => ['required'],
            'courier' => ['required'],
            'status' => ['required'],
            'total' => ['required'],
        ]);

        $report->update($data);

        return to_route('admin.reports.index')
            ->with('success', 'Report updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @return Response
     */
    public function destroy(Report $report)
    {
        abort_unless(request()->user()->is('admin'), 403, 'You don\'t have permission.');
        $report->delete();

        return to_route('admin.reports.index')
            ->with('success', 'Report deleted successfully.');
    }

    public function stock(Request $request)
    {
        abort_if(request()->user()->is(['salesman', 'uploader']), 403, 'You don\'t have permission.');

        $selectedGroup = (string) $request->get('group', 'all');

        $products = Product::with('parent')
            ->whereShouldTrack(true)
            ->orderBy('stock_count')
            ->where('stock_count', '>=', 0)
            ->get();

        // Unique stock groups present among tracked products or distinct groups
        $uniqueGroupsFromProducts = $products->pluck('stock_group')
            ->map(fn ($group) => trim((string) $group))
            ->filter()
            ->unique();

        $uniqueGroupsFromDb = Product::stockGroups();

        // Custom groups sorted, uncategorized placed at the end
        $customGroups = $uniqueGroupsFromProducts
            ->merge($uniqueGroupsFromDb)
            ->unique()
            ->filter(fn ($group) => strtolower($group) !== 'uncategorized')
            ->sort(fn ($a, $b) => strcasecmp($a, $b))
            ->values();

        $hasUncategorized = $products->contains(fn ($p) => strtolower($p->stock_group) === 'uncategorized')
            || $uniqueGroupsFromDb->contains(fn ($g) => strtolower($g) === 'uncategorized');

        $stockGroups = $customGroups;
        if ($hasUncategorized) {
            $stockGroups->push('uncategorized');
        }

        // Counts per group for badges
        $groupCounts = $products->groupBy(fn ($p) => strtolower($p->stock_group ?: 'uncategorized'))
            ->map->count();

        $stats = Product::stockStatistics();

        return view('admin.reports.stock', array_merge([
            'products' => $products,
            'stockGroups' => $stockGroups,
            'selectedGroup' => $selectedGroup,
            'groupCounts' => $groupCounts,
        ], $stats));
    }

    public function customer(Request $request)
    {
        abort_if(request()->user()->is(['salesman', 'uploader']), 403, 'You don\'t have permission.');
        $_start = Date::parse(\request('start_d', date('Y-m-d')));
        $start = $_start->format('Y-m-d');
        $_end = Date::parse(\request('end_d'));
        $end = $_end->format('Y-m-d');
        $type = $request->get('date_type', 'status_at');
        $top = $request->get('top_by', 'order_amount');

        $query = User::withWhereHas('orders', function ($query) use ($type, $_start, $_end): void {
            $query->where('status', 'DELIVERED')
                ->whereBetween($type, [
                    $_start->startOfDay()->toDateTimeString(),
                    $_end->endOfDay()->toDateTimeString(),
                ]);
        });

        $users = $query->get()->map(function ($user) {
            $user->order_amount = $user->orders->sum('data.subtotal')
                + $user->orders->sum('data.shipping_cost')
                - $user->orders->sum('data.discount');
            $user->order_count = $user->orders->count();

            return $user;
        })->sortByDesc($top);

        return view('admin.reports.customer', [
            'users' => $users,
            'start' => $start,
            'end' => $end,
        ]);
    }

    public function products(Request $request, ProductMovementReportService $movementReportService): View
    {
        abort_if(request()->user()->is(['salesman', 'uploader']), 403, 'You don\'t have permission.');

        $showAll = $request->boolean('all');
        $search = $request->filled('search') ? trim((string) $request->input('search')) : null;
        $selectedMonth = null;

        if ($showAll) {
            $startDate = '1970-01-01';
            $endDate = now()->endOfMonth()->toDateString();
        } elseif ($request->filled('month')) {
            $selectedMonth = (string) $request->input('month');
            $startDate = Carbon::parse($selectedMonth.'-01')->startOfMonth()->toDateString();
            $endDate = Carbon::parse($selectedMonth.'-01')->endOfMonth()->toDateString();
        } elseif ($request->filled('start_d') || $request->filled('end_d')) {
            $startDate = $this->parseReportDate($request->input('start_d'), now()->startOfMonth());
            $endDate = $this->parseReportDate($request->input('end_d'), now()->endOfMonth());
        } else {
            $selectedMonth = now()->format('Y-m');
            $startDate = now()->startOfMonth()->toDateString();
            $endDate = now()->endOfMonth()->toDateString();
        }

        $report = $movementReportService->buildUnifiedProductsReport($startDate, $endDate, $showAll, $search);

        return view('admin.reports.products', array_merge($report, [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'selectedMonth' => $selectedMonth,
            'showAll' => $showAll,
            'search' => $search,
        ]));
    }

    private function parseReportDate(mixed $value, Carbon $fallback): string
    {
        try {
            return is_string($value) && $value !== ''
                ? Carbon::parse($value)->toDateString()
                : $fallback->toDateString();
        } catch (\Throwable) {
            return $fallback->toDateString();
        }
    }
}

@extends('layouts.light.master')

@section('title', 'Products Movement Report')

@push('css')
    <style>
        .kpi-card {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #fff;
            transition: all 0.2s ease;
        }
        .kpi-card:hover {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        }
        .table-products-report th,
        .table-products-report td {
            vertical-align: middle !important;
            font-size: 13px;
        }
        @media print {
            .page-main-header,
            .main-nav,
            .sidebar-wrapper,
            .breadcrumb,
            .breadcrumb-right,
            .no-print,
            .btn,
            footer {
                display: none !important;
            }
            .page-body, .container-fluid {
                padding: 0 !important;
                margin: 0 !important;
            }
            #print-products-report-header {
                display: block !important;
                margin-bottom: 20px;
                border-bottom: 2px solid #000;
                padding-bottom: 12px;
            }
            .card {
                border: none !important;
                box-shadow: none !important;
                margin-bottom: 20px !important;
            }
            .card-header {
                background: #f8fafc !important;
                color: #000 !important;
                border: 1px solid #ccc !important;
            }
            table {
                width: 100% !important;
                border-collapse: collapse !important;
            }
            th, td {
                border: 1px solid #ddd !important;
                color: #000 !important;
            }
        }
    </style>
@endpush

@section('breadcrumb-title')
    <h3>Products Movement Report</h3>
@endsection

@section('breadcrumb-items')
    <li class="breadcrumb-item">Reports</li>
    <li class="breadcrumb-item active">Products</li>
@endsection

@section('breadcrumb-right')
    <div class="d-flex align-items-center flex-wrap no-print" style="gap: 8px;">
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">
            <i class="fa fa-print mr-1"></i> Print Report
        </button>
        <a href="{{ route('admin.purchases.report') }}" class="btn btn-outline-primary btn-sm">
            <i class="fa fa-shopping-bag mr-1"></i> Purchases
        </a>
        <a href="{{ route('admin.purchase-returns.index') }}" class="btn btn-outline-warning btn-sm font-weight-bold text-dark">
            <i class="fa fa-reply-all mr-1"></i> Purchase Returns
        </a>
        @if(config('accounting.enabled', true) && auth('admin')->user()?->is('admin'))
            <a href="{{ route('admin.accounting.shipments.index') }}" class="btn btn-outline-info btn-sm">
                <i class="fa fa-truck mr-1"></i> Shipments
            </a>
            <a href="{{ route('admin.accounting.settlements.index') }}" class="btn btn-outline-success btn-sm">
                <i class="fa fa-money mr-1"></i> Settlements
            </a>
            <a href="{{ route('admin.accounting.returns.index') }}" class="btn btn-outline-danger btn-sm">
                <i class="fa fa-undo mr-1"></i> Courier Returns
            </a>
        @endif
    </div>
@endsection

@section('content')
<!-- Print Header (Visible only on print) -->
<div id="print-products-report-header" style="display: none;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start;">
        <div>
            <h2 style="margin: 0; font-size: 22px; font-weight: bold; color: #1e293b;">Products Movement Report</h2>
            <div style="font-size: 13px; color: #64748b; margin-top: 4px;">
                Purchased, Purchase Return, Shipped, Courier Settlement (Payout), Courier Return &amp; Stock Adjustments
            </div>
        </div>
        <div style="text-align: right; font-size: 12px; color: #475569;">
            <div>
                <strong>Selected Period:</strong>
                @if($showAll)
                    All Time
                @else
                    {{ \Carbon\Carbon::parse($startDate)->format('M d, Y') }} — {{ \Carbon\Carbon::parse($endDate)->format('M d, Y') }}
                @endif
            </div>
            <div><strong>Generated:</strong> {{ now()->format('M d, Y h:i A') }}</div>
        </div>
    </div>
    <div style="margin-top: 15px; padding: 10px; background: #f8fafc; border: 1px solid #cbd5e1; display: flex; justify-content: space-between; font-size: 12px; flex-wrap: wrap; gap: 10px;">
        <span><strong>Active Products:</strong> {{ number_format($periodTotals['unique_products']) }}</span>
        <span><strong>Purchased:</strong> {{ number_format($periodTotals['purchased_qty']) }} pcs</span>
        <span><strong>Purchase Return:</strong> {{ number_format($periodTotals['purchase_return_qty']) }} pcs</span>
        <span><strong>Shipped:</strong> {{ number_format($periodTotals['shipped_qty']) }} pcs</span>
        <span><strong>Payout Settled:</strong> {{ number_format($periodTotals['payout_qty']) }} pcs</span>
        <span><strong>Courier Returned:</strong> {{ number_format($periodTotals['courier_return_qty']) }} pcs</span>
    </div>
</div>

<div class="container-fluid mb-5 pb-5">
    <!-- Filter Bar -->
    <div class="card shadow-sm border mb-4 no-print" style="background: #ffffff;">
        <div class="card-body p-3">
            <form method="GET" action="{{ route('admin.reports.products') }}" class="form-row align-items-end">
                <div class="form-group col-lg-2 col-md-3 mb-2">
                    <label for="filter_month" class="small font-weight-bold text-dark"><i class="fa fa-calendar mr-1 text-primary"></i> Month</label>
                    <input id="filter_month" type="month" name="month" class="form-control form-control-sm text-dark font-weight-bold" value="{{ $selectedMonth }}" onchange="this.form.submit()">
                </div>
                <div class="form-group col-lg-2 col-md-3 mb-2">
                    <label for="start_d" class="small font-weight-bold text-dark">From Date</label>
                    <input id="start_d" type="date" name="start_d" class="form-control form-control-sm text-dark font-weight-bold" value="{{ $showAll ? '' : $startDate }}">
                </div>
                <div class="form-group col-lg-2 col-md-3 mb-2">
                    <label for="end_d" class="small font-weight-bold text-dark">To Date</label>
                    <input id="end_d" type="date" name="end_d" class="form-control form-control-sm text-dark font-weight-bold" value="{{ $showAll ? '' : $endDate }}">
                </div>
                <div class="form-group col-lg-3 col-md-3 mb-2">
                    <label for="search" class="small font-weight-bold text-dark"><i class="fa fa-search mr-1 text-primary"></i> Product / SKU</label>
                    <input id="search" type="text" name="search" class="form-control form-control-sm text-dark" value="{{ $search }}" placeholder="Filter by product name or SKU...">
                </div>
                <div class="form-group col-lg-3 col-md-12 mb-2 d-flex" style="gap: 6px;">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1 font-weight-bold">
                        <i class="fa fa-filter mr-1"></i> Filter
                    </button>
                    <a href="{{ route('admin.reports.products', array_filter(['all' => 1, 'search' => $search])) }}" class="btn btn-outline-info btn-sm font-weight-bold">
                        All Time
                    </a>
                    <a href="{{ route('admin.reports.products') }}" class="btn btn-light border btn-sm text-dark font-weight-bold" title="Reset to Current Month">
                        <i class="fa fa-refresh"></i>
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Period Summary KPI Cards -->
    <div class="row mb-4">
        <div class="col-xl-2 col-md-4 col-sm-6 mb-3">
            <div class="kpi-card p-3 shadow-sm h-100" style="border-left: 4px solid #3b82f6 !important;">
                <span class="text-muted small d-block">Purchased</span>
                <h4 class="font-roboto font-weight-bold mb-0 mt-1 text-primary">{{ number_format($periodTotals['purchased_qty']) }} <small class="text-muted" style="font-size: 12px;">pcs</small></h4>
                <small class="text-dark font-weight-bold">{!! theMoney($periodTotals['purchased_amount']) !!}</small>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-sm-6 mb-3">
            <div class="kpi-card p-3 shadow-sm h-100" style="border-left: 4px solid #f59e0b !important;">
                <span class="text-muted small d-block">Purchase Return</span>
                <h4 class="font-roboto font-weight-bold mb-0 mt-1 text-warning">{{ number_format($periodTotals['purchase_return_qty']) }} <small class="text-muted" style="font-size: 12px;">pcs</small></h4>
                <small class="text-dark font-weight-bold">{!! theMoney($periodTotals['purchase_return_amount']) !!}</small>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-sm-6 mb-3">
            <div class="kpi-card p-3 shadow-sm h-100" style="border-left: 4px solid #6366f1 !important;">
                <span class="text-muted small d-block">Shipped to Courier</span>
                <h4 class="font-roboto font-weight-bold mb-0 mt-1" style="color: #6366f1;">{{ number_format($periodTotals['shipped_qty']) }} <small class="text-muted" style="font-size: 12px;">pcs</small></h4>
                <small class="text-dark font-weight-bold">{!! theMoney($periodTotals['shipped_cost']) !!}</small>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-sm-6 mb-3">
            <div class="kpi-card p-3 shadow-sm h-100" style="border-left: 4px solid #10b981 !important;">
                <span class="text-muted small d-block">Payout Settled</span>
                <h4 class="font-roboto font-weight-bold mb-0 mt-1 text-success">{{ number_format($periodTotals['payout_qty']) }} <small class="text-muted" style="font-size: 12px;">pcs</small></h4>
                <small class="text-dark font-weight-bold d-block">COGS: {!! theMoney($periodTotals['payout_cost']) !!}</small>
                <small class="text-success font-weight-bold d-block">Sales: {!! theMoney($periodTotals['payout_sales']) !!}</small>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-sm-6 mb-3">
            <div class="kpi-card p-3 shadow-sm h-100" style="border-left: 4px solid #ef4444 !important;">
                <span class="text-muted small d-block">Courier Returned</span>
                <h4 class="font-roboto font-weight-bold mb-0 mt-1 text-danger">{{ number_format($periodTotals['courier_return_qty']) }} <small class="text-muted" style="font-size: 12px;">pcs</small></h4>
                <small class="text-dark font-weight-bold">{!! theMoney($periodTotals['courier_return_cost']) !!}</small>
            </div>
        </div>
        <div class="col-xl-2 col-md-4 col-sm-6 mb-3">
            <div class="kpi-card p-3 shadow-sm h-100" style="border-left: 4px solid #64748b !important;">
                <span class="text-muted small d-block">Stock Adjustments</span>
                <h4 class="font-roboto font-weight-bold mb-0 mt-1 text-dark">{{ number_format($periodTotals['adjustment_qty']) }} <small class="text-muted" style="font-size: 12px;">pcs</small></h4>
                <small class="text-dark font-weight-bold">{!! theMoney($periodTotals['adjustment_cost']) !!}</small>
            </div>
        </div>
    </div>

    <!-- Main Product-wise Breakdown Table -->
    <div class="card shadow-sm border mb-4" style="background: #ffffff;">
        <div class="card-header p-3 bg-light border-bottom d-flex justify-content-between align-items-center flex-wrap" style="gap: 12px;">
            <h5 class="mb-0 font-weight-bold text-dark">
                <i class="fa fa-cubes text-primary mr-1"></i>
                Product-wise Movement Detail
                <span class="badge badge-light-primary text-primary ml-2 font-weight-normal" style="font-size: 13px;">
                    @if($showAll)
                        All Time
                    @else
                        {{ \Carbon\Carbon::parse($startDate)->format('M d, Y') }} — {{ \Carbon\Carbon::parse($endDate)->format('M d, Y') }}
                    @endif
                </span>
            </h5>
            <span class="text-muted small font-weight-bold">
                Showing {{ number_format($products->count()) }} active {{ \Illuminate\Support\Str::plural('product', $products->count()) }}
            </span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-bordered table-products-report mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th style="width: 45px;">#</th>
                            <th style="width: 100px;">SKU</th>
                            <th style="min-width: 240px;">Product Name</th>
                            <th class="text-center" style="width: 90px;">Stock</th>
                            <th class="text-right" style="width: 130px;">Purchased</th>
                            <th class="text-right" style="width: 130px;">Purchase Return</th>
                            <th class="text-right" style="width: 130px;">Shipped</th>
                            <th class="text-right" style="width: 145px;">Payout Settled</th>
                            <th class="text-right" style="width: 130px;">Courier Return</th>
                            <th class="text-right" style="width: 120px;">Stock Adj.</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($products as $index => $prod)
                            <tr>
                                <td class="text-muted font-roboto">{{ $index + 1 }}</td>
                                <td class="font-roboto font-weight-bold text-muted">{{ $prod['sku'] }}</td>
                                <td>
                                    @if(!empty($prod['edit_id']))
                                        <a href="{{ route('admin.products.edit', $prod['edit_id']) }}" target="_blank" class="font-weight-bold text-dark">
                                            {{ $prod['product_name'] }}
                                        </a>
                                    @else
                                        <div class="font-weight-bold text-dark">{{ $prod['product_name'] }}</div>
                                    @endif
                                    @if($prod['avg_purchase_price'] > 0)
                                        <div class="small text-muted">Avg Cost: {!! theMoney($prod['avg_purchase_price']) !!}</div>
                                    @endif
                                </td>
                                <td class="text-center font-roboto">
                                    @if($prod['current_stock'] !== null)
                                        <span class="badge {{ $prod['current_stock'] > 0 ? 'badge-light border text-dark' : 'badge-danger' }} px-2 py-1 font-weight-bold">
                                            {{ number_format($prod['current_stock']) }}
                                        </span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td class="text-right font-roboto">
                                    @if($prod['purchased_qty'] > 0)
                                        <div class="font-weight-bold text-primary">{{ number_format($prod['purchased_qty']) }} pcs</div>
                                        <div class="small text-muted">{!! theMoney($prod['purchased_amount']) !!}</div>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td class="text-right font-roboto">
                                    @if($prod['purchase_return_qty'] > 0)
                                        <div class="font-weight-bold text-warning">{{ number_format($prod['purchase_return_qty']) }} pcs</div>
                                        <div class="small text-muted">{!! theMoney($prod['purchase_return_amount']) !!}</div>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td class="text-right font-roboto">
                                    @if($prod['shipped_qty'] > 0)
                                        <div class="font-weight-bold text-dark">{{ number_format($prod['shipped_qty']) }} pcs</div>
                                        @if($prod['shipped_cost'] > 0)
                                            <div class="small text-muted">{!! theMoney($prod['shipped_cost']) !!}</div>
                                        @endif
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td class="text-right font-roboto">
                                    @if($prod['payout_qty'] > 0)
                                        <div class="font-weight-bold text-success">{{ number_format($prod['payout_qty']) }} pcs</div>
                                        @if($prod['payout_cost'] > 0)
                                            <div class="small text-muted">Cost: {!! theMoney($prod['payout_cost']) !!}</div>
                                        @endif
                                        @if($prod['payout_sales'] > 0)
                                            <div class="small text-success">Sales: {!! theMoney($prod['payout_sales']) !!}</div>
                                        @endif
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td class="text-right font-roboto">
                                    @if($prod['courier_return_qty'] > 0)
                                        <div class="font-weight-bold text-danger">{{ number_format($prod['courier_return_qty']) }} pcs</div>
                                        @if($prod['courier_return_cost'] > 0)
                                            <div class="small text-muted">{!! theMoney($prod['courier_return_cost']) !!}</div>
                                        @endif
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td class="text-right font-roboto">
                                    @if($prod['adjustment_qty'] > 0)
                                        <div class="font-weight-bold text-dark">{{ number_format($prod['adjustment_qty']) }} pcs</div>
                                        @if($prod['adjustment_cost'] > 0)
                                            <div class="small text-muted">{!! theMoney($prod['adjustment_cost']) !!}</div>
                                        @endif
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center text-muted py-4">
                                    No product activity found for this period.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot style="background-color: #f1f5f9; border-top: 2px solid #94a3b8;">
                        <tr>
                            <th colspan="4" class="font-weight-bold text-dark">
                                Period Total ({{ number_format($periodTotals['unique_products']) }} products):
                            </th>
                            <th class="text-right font-roboto font-weight-bold text-primary">
                                <div>{{ number_format($periodTotals['purchased_qty']) }} pcs</div>
                                <div class="small text-dark">{!! theMoney($periodTotals['purchased_amount']) !!}</div>
                            </th>
                            <th class="text-right font-roboto font-weight-bold text-warning">
                                <div>{{ number_format($periodTotals['purchase_return_qty']) }} pcs</div>
                                <div class="small text-dark">{!! theMoney($periodTotals['purchase_return_amount']) !!}</div>
                            </th>
                            <th class="text-right font-roboto font-weight-bold text-dark">
                                <div>{{ number_format($periodTotals['shipped_qty']) }} pcs</div>
                                <div class="small">{!! theMoney($periodTotals['shipped_cost']) !!}</div>
                            </th>
                            <th class="text-right font-roboto font-weight-bold text-success">
                                <div>{{ number_format($periodTotals['payout_qty']) }} pcs</div>
                                <div class="small text-dark">{!! theMoney($periodTotals['payout_cost']) !!}</div>
                            </th>
                            <th class="text-right font-roboto font-weight-bold text-danger">
                                <div>{{ number_format($periodTotals['courier_return_qty']) }} pcs</div>
                                <div class="small text-dark">{!! theMoney($periodTotals['courier_return_cost']) !!}</div>
                            </th>
                            <th class="text-right font-roboto font-weight-bold text-dark">
                                <div>{{ number_format($periodTotals['adjustment_qty']) }} pcs</div>
                                <div class="small">{!! theMoney($periodTotals['adjustment_cost']) !!}</div>
                            </th>
                        </tr>
                    </tfoot>
                </table>
            </div>
            @php
                $hasUnifiedDiff = ($search === null || trim($search) === '') && (
                    abs((float) $periodTotals['shipped_cost'] - (float) ($periodTotals['shipped_line_cost'] ?? $periodTotals['shipped_cost'])) > 0.01
                    || abs((float) $periodTotals['payout_cost'] - (float) ($periodTotals['payout_line_cost'] ?? $periodTotals['payout_cost'])) > 0.01
                    || abs((float) $periodTotals['payout_sales'] - (float) ($periodTotals['payout_line_sales'] ?? $periodTotals['payout_sales'])) > 0.01
                    || abs((float) $periodTotals['courier_return_cost'] - (float) ($periodTotals['courier_return_line_cost'] ?? $periodTotals['courier_return_cost'])) > 0.01
                    || abs((float) $periodTotals['adjustment_cost'] - (float) ($periodTotals['adjustment_line_cost'] ?? $periodTotals['adjustment_cost'])) > 0.01
                );
            @endphp
            @if($hasUnifiedDiff)
                <div class="px-3 py-2 bg-light border-top small text-muted">
                    <i class="fa fa-info-circle mr-1 text-primary"></i>
                    Totals in summary cards and footer reflect actual posted <strong>General Ledger</strong> amounts (including older entries without item-level prices and manual courier payout overrides/discounts).
                </div>
            @endif
        </div>
    </div>

    <!-- All-Time Monthly Overview Table -->
    <div class="card shadow-sm border mb-4" style="background: #ffffff;">
        <div class="card-header p-3 bg-light border-bottom d-flex justify-content-between align-items-center flex-wrap" style="gap: 8px;">
            <h5 class="mb-0 font-weight-bold text-dark">
                <i class="fa fa-calendar text-primary mr-2"></i> Monthly Product Movement Overview
            </h5>
            <span class="text-muted small">Latest 3 months (current &amp; previous 2) — quantities and values across every movement channel</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-bordered table-products-report mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th style="min-width: 150px;">Month</th>
                            <th class="text-right">Purchased</th>
                            <th class="text-right">Purchase Return</th>
                            <th class="text-right">Shipped</th>
                            <th class="text-right">Payout Settled</th>
                            <th class="text-right">Courier Return</th>
                            <th class="text-right">Stock Adj.</th>
                            <th class="text-center no-print" style="width: 110px;">Filter Month</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($monthlyBreakdown as $m)
                            @php
                                $isCurrentSelection = ($selectedMonth === $m['month']);
                            @endphp
                            <tr class="{{ $isCurrentSelection ? 'table-primary font-weight-bold' : '' }}">
                                <td class="font-roboto font-weight-bold text-dark">
                                    <i class="fa fa-calendar-check-o text-muted mr-1"></i> {{ $m['month_label'] }}
                                    @if($isCurrentSelection)
                                        <span class="badge badge-primary ml-1">Selected</span>
                                    @endif
                                </td>
                                <td class="text-right font-roboto">
                                    <div class="font-weight-bold text-primary">{{ number_format($m['purchased_qty']) }} pcs</div>
                                    <div class="small text-muted">{!! theMoney($m['purchased_amount']) !!}</div>
                                </td>
                                <td class="text-right font-roboto">
                                    @if($m['purchase_return_qty'] > 0)
                                        <div class="font-weight-bold text-warning">{{ number_format($m['purchase_return_qty']) }} pcs</div>
                                        <div class="small text-muted">{!! theMoney($m['purchase_return_amount']) !!}</div>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td class="text-right font-roboto">
                                    <div class="font-weight-bold text-dark">{{ number_format($m['shipped_qty']) }} pcs</div>
                                    <div class="small text-muted">{!! theMoney($m['shipped_cost']) !!}</div>
                                </td>
                                <td class="text-right font-roboto">
                                    <div class="font-weight-bold text-success">{{ number_format($m['payout_qty']) }} pcs</div>
                                    <div class="small text-muted">{!! theMoney($m['payout_cost']) !!}</div>
                                </td>
                                <td class="text-right font-roboto">
                                    <div class="font-weight-bold text-danger">{{ number_format($m['courier_return_qty']) }} pcs</div>
                                    <div class="small text-muted">{!! theMoney($m['courier_return_cost']) !!}</div>
                                </td>
                                <td class="text-right font-roboto">
                                    @if($m['adjustment_qty'] > 0)
                                        <div class="font-weight-bold text-dark">{{ number_format($m['adjustment_qty']) }} pcs</div>
                                        <div class="small text-muted">{!! theMoney($m['adjustment_cost']) !!}</div>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td class="text-center no-print">
                                    <a href="{{ route('admin.reports.products', array_filter(['month' => $m['month'], 'search' => $search])) }}" class="btn btn-outline-primary btn-xs font-weight-bold">
                                        <i class="fa fa-filter mr-1"></i> View Month
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">No monthly records found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot style="background-color: #f1f5f9; border-top: 2px solid #94a3b8;">
                        <tr>
                            <th class="font-weight-bold text-dark">3-Month Total Summation:</th>
                            <th class="text-right font-roboto font-weight-bold text-primary">
                                <div>{{ number_format($monthTotals['purchased_qty']) }} pcs</div>
                                <div class="small text-dark">{!! theMoney($monthTotals['purchased_amount']) !!}</div>
                            </th>
                            <th class="text-right font-roboto font-weight-bold text-warning">
                                <div>{{ number_format($monthTotals['purchase_return_qty']) }} pcs</div>
                                <div class="small text-dark">{!! theMoney($monthTotals['purchase_return_amount']) !!}</div>
                            </th>
                            <th class="text-right font-roboto font-weight-bold text-dark">
                                <div>{{ number_format($monthTotals['shipped_qty']) }} pcs</div>
                                <div class="small">{!! theMoney($monthTotals['shipped_cost']) !!}</div>
                            </th>
                            <th class="text-right font-roboto font-weight-bold text-success">
                                <div>{{ number_format($monthTotals['payout_qty']) }} pcs</div>
                                <div class="small text-dark">{!! theMoney($monthTotals['payout_cost']) !!}</div>
                            </th>
                            <th class="text-right font-roboto font-weight-bold text-danger">
                                <div>{{ number_format($monthTotals['courier_return_qty']) }} pcs</div>
                                <div class="small text-dark">{!! theMoney($monthTotals['courier_return_cost']) !!}</div>
                            </th>
                            <th class="text-right font-roboto font-weight-bold text-dark">
                                <div>{{ number_format($monthTotals['adjustment_qty']) }} pcs</div>
                                <div class="small">{!! theMoney($monthTotals['adjustment_cost']) !!}</div>
                            </th>
                            <th class="no-print"></th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

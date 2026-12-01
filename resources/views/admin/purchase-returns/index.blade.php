@extends('layouts.light.master')

@section('title', 'Purchase Returns & History')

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
        .nav-tabs .nav-link {
            font-weight: 600;
            color: #64748b;
            border: none;
            border-bottom: 3px solid transparent;
            padding: 10px 18px;
        }
        .nav-tabs .nav-link.active {
            color: #f59e0b;
            background: transparent;
            border-bottom: 3px solid #f59e0b;
        }
        @media print {
            .page-main-header,
            .main-nav,
            .sidebar-wrapper,
            .breadcrumb,
            .breadcrumb-right,
            .no-print,
            .nav-tabs,
            .btn,
            footer {
                display: none !important;
            }
            .page-body, .container-fluid {
                padding: 0 !important;
                margin: 0 !important;
            }
            .tab-pane {
                display: block !important;
                opacity: 1 !important;
                visibility: visible !important;
                margin-bottom: 20px !important;
            }
            #print-purchase-returns-header {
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
    <h3>Purchase Returns &amp; History</h3>
@endsection

@section('breadcrumb-items')
    <li class="breadcrumb-item"><a href="{{ route('admin.purchases.index') }}">Purchases</a></li>
    <li class="breadcrumb-item active">Purchase Returns</li>
@endsection

@section('breadcrumb-right')
    <div class="d-flex align-items-center flex-wrap no-print" style="gap: 8px;">
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">
            <i class="fa fa-print mr-1"></i> Print Report
        </button>
        <a href="{{ route('admin.purchase-returns.create') }}" class="btn btn-primary btn-sm font-weight-bold">
            <i class="fa fa-plus mr-1"></i> New Purchase Return
        </a>
        <a href="{{ route('admin.purchases.index') }}" class="btn btn-outline-primary btn-sm">
            <i class="fa fa-shopping-bag mr-1"></i> Purchases
        </a>
    </div>
@endsection

@section('content')
<!-- Print Header -->
<div id="print-purchase-returns-header" style="display: none;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start;">
        <div>
            <h2 style="margin: 0; font-size: 22px; font-weight: bold; color: #1e293b;">Purchase Returns &amp; Supplier Adjustment Report</h2>
            <div style="font-size: 13px; color: #64748b; margin-top: 4px;">
                Returned stock deductions, supplier due adjustments, cash refunds &amp; product breakdown
            </div>
        </div>
        <div style="text-align: right; font-size: 12px; color: #475569;">
            <div>
                <strong>Period:</strong>
                @if($showAll)
                    All Time
                @else
                    {{ \Carbon\Carbon::parse($startDate)->format('M d, Y') }} — {{ \Carbon\Carbon::parse($endDate)->format('M d, Y') }}
                @endif
            </div>
            <div><strong>Generated:</strong> {{ now()->format('M d, Y h:i A') }}</div>
        </div>
    </div>
    <div style="margin-top: 15px; padding: 10px; background: #f8fafc; border: 1px solid #cbd5e1; display: flex; justify-content: space-between; font-size: 13px;">
        <span><strong>Return Vouchers:</strong> {{ number_format($periodStats['count']) }}</span>
        <span><strong>Units Returned:</strong> {{ number_format($periodStats['total_qty']) }} pcs</span>
        <span><strong>Total Return Value:</strong> {!! theMoney($periodStats['total_amount']) !!}</span>
        <span><strong>Due Adjusted:</strong> {!! theMoney($periodStats['due_adjusted']) !!}</span>
    </div>
</div>

<div class="container-fluid pb-5 mb-5" style="padding-bottom: 80px;">
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show shadow-sm no-print" role="alert">
            <i class="fa fa-check-circle mr-1"></i> {{ session('success') }}
            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
    @endif

    <!-- Filter Bar -->
    <div class="card shadow-sm border mb-4 no-print" style="background: #ffffff;">
        <div class="card-body p-3">
            <form method="GET" action="{{ route('admin.purchase-returns.index') }}" class="form-row align-items-end">
                <div class="form-group col-lg-2 col-md-3 mb-2">
                    <label for="filter_month" class="small font-weight-bold text-dark"><i class="fa fa-calendar mr-1 text-primary"></i> Month</label>
                    <input id="filter_month" type="month" name="month" class="form-control form-control-sm text-dark font-weight-bold" value="{{ request('month') }}" onchange="this.form.submit()">
                </div>
                <div class="form-group col-lg-2 col-md-3 mb-2">
                    <label for="start_d" class="small font-weight-bold text-dark">From Date</label>
                    <input id="start_d" type="date" name="start_d" class="form-control form-control-sm text-dark font-weight-bold" value="{{ $startDate }}">
                </div>
                <div class="form-group col-lg-2 col-md-3 mb-2">
                    <label for="end_d" class="small font-weight-bold text-dark">To Date</label>
                    <input id="end_d" type="date" name="end_d" class="form-control form-control-sm text-dark font-weight-bold" value="{{ $endDate }}">
                </div>
                <div class="form-group col-lg-3 col-md-3 mb-2">
                    <label for="supplier_id" class="small font-weight-bold text-dark"><i class="fa fa-user mr-1 text-primary"></i> Supplier</label>
                    <select id="supplier_id" name="supplier_id" class="form-control form-control-sm text-dark font-weight-bold">
                        <option value="">-- All Suppliers --</option>
                        @foreach($suppliers as $sup)
                            <option value="{{ $sup->id }}" {{ (int) $supplierId === (int) $sup->id ? 'selected' : '' }}>
                                {{ $sup->name }}@if($sup->company_name) ({{ $sup->company_name }})@endif
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-lg-3 col-md-12 mb-2 d-flex" style="gap: 6px;">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1 font-weight-bold">
                        <i class="fa fa-filter mr-1"></i> Filter
                    </button>
                    <a href="{{ route('admin.purchase-returns.index', array_filter(['all' => 1, 'supplier_id' => $supplierId])) }}" class="btn btn-outline-info btn-sm font-weight-bold" title="Show All Return History">
                        All Time
                    </a>
                    <a href="{{ route('admin.purchase-returns.index') }}" class="btn btn-light border btn-sm text-dark font-weight-bold" title="Reset Filters">
                        <i class="fa fa-refresh"></i>
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Period KPI Cards -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="kpi-card p-3 shadow-sm h-100" style="border-left: 4px solid #f59e0b !important;">
                <span class="text-muted small d-block">Return Vouchers</span>
                <h4 class="font-roboto font-weight-bold mb-0 mt-1 text-dark">{{ number_format($periodStats['count']) }}</h4>
                <small class="text-muted">
                    {{ $showAll ? 'All time records' : (\Carbon\Carbon::parse($startDate)->format('M d') . ' — ' . \Carbon\Carbon::parse($endDate)->format('M d, Y')) }}
                </small>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="kpi-card p-3 shadow-sm h-100" style="border-left: 4px solid #3b82f6 !important;">
                <span class="text-muted small d-block">Units Returned to Suppliers</span>
                <h4 class="font-roboto font-weight-bold mb-0 mt-1 text-primary">{{ number_format($periodStats['total_qty']) }} <small class="text-muted" style="font-size: 13px;">pcs</small></h4>
                <small class="text-muted">{{ number_format($periodStats['unique_products']) }} unique {{ \Illuminate\Support\Str::plural('product', $periodStats['unique_products']) }}</small>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="kpi-card p-3 shadow-sm h-100" style="border-left: 4px solid #ef4444 !important;">
                <span class="text-muted small d-block">Total Return Value</span>
                <h4 class="font-roboto font-weight-bold mb-0 mt-1 text-danger">{!! theMoney($periodStats['total_amount']) !!}</h4>
                <small class="text-muted">Deducted from Inventory (#1004)</small>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="kpi-card p-3 shadow-sm h-100" style="border-left: 4px solid #10b981 !important;">
                <span class="text-muted small d-block">Due Adjusted / Cash Refunded</span>
                <h4 class="font-roboto font-weight-bold mb-0 mt-1 text-success">{!! theMoney($periodStats['due_adjusted']) !!}</h4>
                <small class="text-muted">Cash Refund: {!! theMoney($periodStats['refund_amount']) !!}</small>
            </div>
        </div>
    </div>

    <!-- Tabbed History & Reports Card -->
    <div class="card shadow-sm border" style="background: #ffffff;">
        <div class="card-header p-2 bg-light border-bottom no-print">
            <ul class="nav nav-tabs card-header-tabs" id="purchaseReturnTabs" role="tablist">
                <li class="nav-item">
                    <a class="nav-link active" id="vouchers-tab" data-toggle="tab" href="#vouchers-view" role="tab" aria-controls="vouchers-view" aria-selected="true">
                        <i class="fa fa-list mr-1"></i> Return History ({{ $returns->count() }})
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" id="products-tab" data-toggle="tab" href="#products-view" role="tab" aria-controls="products-view" aria-selected="false">
                        <i class="fa fa-cubes mr-1"></i> Product-wise Summary ({{ $productSummary->count() }})
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" id="monthly-tab" data-toggle="tab" href="#monthly-view" role="tab" aria-controls="monthly-view" aria-selected="false">
                        <i class="fa fa-calendar mr-1"></i> Monthly Summary ({{ $monthlyBreakdown->count() }} Months)
                    </a>
                </li>
            </ul>
        </div>

        <div class="card-body p-0">
            <div class="tab-content" id="purchaseReturnTabsContent">
                <!-- TAB 1: RETURN VOUCHERS HISTORY -->
                <div class="tab-pane fade show active" id="vouchers-view" role="tabpanel" aria-labelledby="vouchers-tab">
                    <div class="p-3 bg-white border-bottom d-flex justify-content-between align-items-center">
                        <h6 class="font-weight-bold text-dark mb-0">
                            <i class="fa fa-reply-all text-warning mr-1"></i> Purchase Return Vouchers
                        </h6>
                        <span class="text-muted small">Complete history of supplier product returns and settlements</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover table-bordered mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th style="width: 110px;">Date</th>
                                    <th style="width: 150px;">Return #</th>
                                    <th>Supplier</th>
                                    <th style="width: 130px;">PO / Ref</th>
                                    <th style="width: 140px;">Products</th>
                                    <th class="text-right" style="width: 140px;">Total Amount</th>
                                    <th class="text-right" style="width: 130px;">Cash Refund</th>
                                    <th class="text-right" style="width: 140px;">Due Adjusted</th>
                                    <th class="text-center no-print" style="width: 130px;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($returns as $ret)
                                    @php
                                        $qtySum = (int) $ret->items->sum('quantity');
                                    @endphp
                                    <tr>
                                        <td class="font-roboto font-weight-bold text-muted">{{ $ret->return_date->format('M d, Y') }}</td>
                                        <td class="font-roboto font-weight-bold">
                                            <a href="{{ route('admin.purchase-returns.show', $ret) }}" class="text-primary font-weight-bold">
                                                {{ $ret->return_number ?: ('PR-#'.$ret->id) }}
                                            </a>
                                        </td>
                                        <td>
                                            @if($ret->supplier)
                                                <a href="{{ route('admin.suppliers.show', $ret->supplier) }}" class="font-weight-bold text-dark">
                                                    {{ $ret->supplier->name }}
                                                </a>
                                            @else
                                                —
                                            @endif
                                            @if($ret->notes)
                                                <div class="small text-muted">{{ \Illuminate\Support\Str::limit($ret->notes, 60) }}</div>
                                            @endif
                                        </td>
                                        <td class="small">
                                            @if($ret->purchase)
                                                <a href="{{ route('admin.purchases.show', $ret->purchase) }}" class="badge badge-light-info text-info border">
                                                    {{ $ret->purchase->invoice_number ?: ('PO-#'.$ret->purchase->id) }}
                                                </a>
                                            @endif
                                            @if($ret->reference)
                                                <div class="text-muted">{{ $ret->reference }}</div>
                                            @endif
                                            @if(!$ret->purchase && !$ret->reference)
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="badge badge-light border text-dark">
                                                {{ $ret->items->count() }} {{ \Illuminate\Support\Str::plural('product', $ret->items->count()) }}
                                            </span>
                                            <div class="small text-muted font-roboto">{{ number_format($qtySum) }} pcs</div>
                                        </td>
                                        <td class="text-right font-roboto font-weight-bold text-dark">{!! theMoney($ret->total_amount) !!}</td>
                                        <td class="text-right font-roboto text-success font-weight-bold">
                                            {!! $ret->refund_amount > 0 ? theMoney($ret->refund_amount) : '—' !!}
                                        </td>
                                        <td class="text-right font-roboto text-primary font-weight-bold">
                                            {!! $ret->due_adjusted > 0 ? theMoney($ret->due_adjusted) : '—' !!}
                                        </td>
                                        <td class="text-center no-print">
                                            <div class="btn-group" role="group">
                                                <a href="{{ route('admin.purchase-returns.show', $ret) }}" class="btn btn-outline-info btn-xs" title="View Voucher">
                                                    <i class="fa fa-eye"></i>
                                                </a>
                                                <a href="{{ route('admin.purchase-returns.edit', $ret) }}" class="btn btn-outline-warning btn-xs" title="Edit Return">
                                                    <i class="fa fa-edit"></i>
                                                </a>
                                                <form action="{{ route('admin.purchase-returns.destroy', $ret) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete this purchase return? Stock, supplier balance, and accounting ledger will be reverted.');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-outline-danger btn-xs" title="Delete Return">
                                                        <i class="fa fa-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="9" class="text-center text-muted py-4">No purchase returns recorded for the selected period.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            <tfoot style="background-color: #f1f5f9; border-top: 2px solid #94a3b8;">
                                <tr>
                                    <th colspan="4" class="font-weight-bold text-dark">Period Summation ({{ $periodStats['count'] }} {{ \Illuminate\Support\Str::plural('voucher', $periodStats['count']) }}):</th>
                                    <th class="font-roboto font-weight-bold text-dark">{{ number_format($periodStats['total_qty']) }} pcs</th>
                                    <th class="text-right font-roboto font-weight-bold text-dark">{!! theMoney($periodStats['total_amount']) !!}</th>
                                    <th class="text-right font-roboto font-weight-bold text-success">{!! theMoney($periodStats['refund_amount']) !!}</th>
                                    <th class="text-right font-roboto font-weight-bold text-primary">{!! theMoney($periodStats['due_adjusted']) !!}</th>
                                    <th class="no-print"></th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <!-- TAB 2: PRODUCT-WISE SUMMARY -->
                <div class="tab-pane fade" id="products-view" role="tabpanel" aria-labelledby="products-tab">
                    <div class="p-3 bg-white border-bottom d-flex justify-content-between align-items-center">
                        <h6 class="font-weight-bold text-dark mb-0">
                            <i class="fa fa-cubes text-primary mr-1"></i> Product-wise Purchase Return Summary
                        </h6>
                        <span class="text-muted small">Aggregated quantities and return costs grouped by product for selected period</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover table-bordered mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th style="width: 50px;">#</th>
                                    <th style="width: 110px;">SKU</th>
                                    <th>Product Name</th>
                                    <th class="text-right" style="width: 140px;">Avg Return Price</th>
                                    <th class="text-center" style="width: 130px;">Qty Returned</th>
                                    <th class="text-center" style="width: 110px;">Returns Count</th>
                                    <th class="text-right" style="width: 170px;">Total Return Value</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($productSummary as $idx => $prod)
                                    <tr>
                                        <td class="text-muted font-roboto">{{ $idx + 1 }}</td>
                                        <td class="font-roboto font-weight-bold text-muted">{{ $prod['sku'] }}</td>
                                        <td class="font-weight-bold text-dark">{{ $prod['product_name'] }}</td>
                                        <td class="text-right font-roboto text-muted">{!! theMoney($prod['avg_price']) !!}</td>
                                        <td class="text-center font-roboto font-weight-bold text-dark">{{ number_format($prod['total_qty']) }} pcs</td>
                                        <td class="text-center font-roboto">
                                            <span class="badge badge-light border px-2 py-1 font-weight-bold">{{ $prod['batches_count'] }}</span>
                                        </td>
                                        <td class="text-right font-roboto font-weight-bold text-danger">{!! theMoney($prod['total_cost']) !!}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-4">No product returns in this period.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            <tfoot style="background-color: #f1f5f9; border-top: 2px solid #94a3b8;">
                                <tr>
                                    <th colspan="4" class="font-weight-bold text-dark">Period Product Totals ({{ $productSummary->count() }} products):</th>
                                    <th class="text-center font-roboto font-weight-bold text-dark">{{ number_format($periodStats['total_qty']) }} pcs</th>
                                    <th class="text-center font-roboto font-weight-bold text-dark">{{ number_format($periodStats['count']) }} batches</th>
                                    <th class="text-right font-roboto font-weight-bold text-danger">{!! theMoney($periodStats['total_amount']) !!}</th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <!-- TAB 3: MONTHLY BREAKDOWN -->
                <div class="tab-pane fade" id="monthly-view" role="tabpanel" aria-labelledby="monthly-tab">
                    <div class="p-3 bg-white border-bottom d-flex justify-content-between align-items-center">
                        <h6 class="font-weight-bold text-dark mb-0">
                            <i class="fa fa-calendar text-warning mr-1"></i> Monthly Purchase Return Summary
                        </h6>
                        <span class="text-muted small">All-time monthly return totals and supplier adjustments</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover table-bordered mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th style="min-width: 160px;">Month</th>
                                    <th class="text-center" style="width: 130px;">Vouchers Count</th>
                                    <th class="text-center" style="width: 140px;">Total Qty Returned</th>
                                    <th class="text-right" style="width: 170px;">Total Return Value</th>
                                    <th class="text-right" style="width: 150px;">Cash Refunded</th>
                                    <th class="text-right" style="width: 160px;">Due Adjusted</th>
                                    <th class="text-center no-print" style="width: 120px;">Filter Month</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($monthlyBreakdown as $m)
                                    @php
                                        $isCurrentSelection = (request('month') === $m['month']);
                                    @endphp
                                    <tr class="{{ $isCurrentSelection ? 'table-warning font-weight-bold' : '' }}">
                                        <td class="font-roboto font-weight-bold text-dark">
                                            <i class="fa fa-calendar-check-o text-muted mr-1"></i> {{ $m['month_label'] }}
                                            @if($isCurrentSelection)
                                                <span class="badge badge-warning ml-1">Selected</span>
                                            @endif
                                        </td>
                                        <td class="text-center font-roboto font-weight-bold">{{ number_format($m['count']) }}</td>
                                        <td class="text-center font-roboto font-weight-bold">{{ number_format($m['total_qty']) }} pcs</td>
                                        <td class="text-right font-roboto font-weight-bold text-dark">{!! theMoney($m['total_amount']) !!}</td>
                                        <td class="text-right font-roboto text-success font-weight-bold">{!! theMoney($m['refund_amount']) !!}</td>
                                        <td class="text-right font-roboto text-primary font-weight-bold">{!! theMoney($m['due_adjusted']) !!}</td>
                                        <td class="text-center no-print">
                                            <a href="{{ route('admin.purchase-returns.index', array_filter(['month' => $m['month'], 'supplier_id' => $supplierId])) }}" class="btn btn-outline-primary btn-xs font-weight-bold">
                                                <i class="fa fa-filter mr-1"></i> View Month
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-4">No monthly purchase return records found.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            <tfoot style="background-color: #f1f5f9; border-top: 2px solid #94a3b8;">
                                <tr>
                                    <th class="font-weight-bold text-dark">Grand Total Summation:</th>
                                    <th class="text-center font-roboto font-weight-bold text-dark">{{ number_format($monthTotals['count']) }}</th>
                                    <th class="text-center font-roboto font-weight-bold text-dark">{{ number_format($monthTotals['total_qty']) }} pcs</th>
                                    <th class="text-right font-roboto font-weight-bold text-dark">{!! theMoney($monthTotals['total_amount']) !!}</th>
                                    <th class="text-right font-roboto font-weight-bold text-success">{!! theMoney($monthTotals['refund_amount']) !!}</th>
                                    <th class="text-right font-roboto font-weight-bold text-primary">{!! theMoney($monthTotals['due_adjusted']) !!}</th>
                                    <th class="no-print"></th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

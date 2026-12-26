@extends('layouts.light.master')

@section('title', 'Purchases & Stock Report')

@push('css')
<link href="{{ cdnAsset('datatables.css', 'assets/css/datatables.css') }}" rel="stylesheet" crossorigin="anonymous" referrerpolicy="no-referrer">
<link href="{{ cdnAsset('select2.css', 'assets/css/select2.css') }}" rel="stylesheet" crossorigin="anonymous" referrerpolicy="no-referrer">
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
    @media print {
        .page-main-header,
        .main-nav,
        .sidebar-wrapper,
        .breadcrumb,
        .breadcrumb-right,
        .no-print,
        .btn,
        .dataTables_wrapper .dataTables_length,
        .dataTables_wrapper .dataTables_filter,
        .dataTables_wrapper .dataTables_info,
        .dataTables_wrapper .dataTables_paginate,
        footer {
            display: none !important;
        }
        .page-body, .container-fluid {
            padding: 0 !important;
            margin: 0 !important;
        }
        #print-purchases-header {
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
<h3>Purchases &amp; Stock Report</h3>
@endsection

@section('breadcrumb-items')
<li class="breadcrumb-item">Purchases &amp; Stock Report</li>
@endsection

@section('breadcrumb-right')
<div class="d-flex align-items-center flex-wrap no-print" style="gap: 8px;">
    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">
        <i class="fa fa-print mr-1"></i> Print Report
    </button>
    <a href="{{ route('admin.purchases.report') }}" class="btn btn-outline-info btn-sm font-weight-bold">
        <i class="fa fa-bar-chart mr-1"></i> Detailed Report
    </a>
    <a href="{{ route('admin.purchase-returns.index') }}" class="btn btn-outline-warning btn-sm font-weight-bold text-dark">
        <i class="fa fa-reply-all mr-1"></i> Purchase Returns
    </a>
    <a href="{{ route('admin.reports.products') }}" class="btn btn-outline-primary btn-sm font-weight-bold">
        <i class="fa fa-cubes mr-1"></i> All Products Report
    </a>
    <a href="{{ route('admin.purchases.create') }}" class="btn btn-primary btn-sm font-weight-bold">
        <i class="fa fa-plus mr-1"></i> Add Purchase
    </a>
</div>
@endsection

@section('content')
<!-- Print Header (Visible on print) -->
<div id="print-purchases-header" style="display: none;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start;">
        <div>
            <h2 style="margin: 0; font-size: 22px; font-weight: bold; color: #1e293b;">Purchases &amp; Stock Report</h2>
            <div style="font-size: 13px; color: #64748b; margin-top: 4px;">
                Procurement overview, purchased products, supplier bills, payment status &amp; stock statistics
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
        <span><strong>Purchase Orders:</strong> {{ number_format($periodStats['count']) }}</span>
        <span><strong>Unique Products:</strong> {{ number_format($periodStats['unique_products']) }}</span>
        <span><strong>Units Purchased:</strong> {{ number_format($periodStats['total_qty']) }} pcs</span>
        <span><strong>Total Purchase Value:</strong> {!! theMoney($periodStats['total_amount']) !!}</span>
    </div>
</div>

<div class="container-fluid mb-5 pb-5">
    <!-- Current Warehouse Stock Summary Cards -->
    <div class="row mb-3">
        <div class="col-md-4 mb-3">
            <div class="text-white rounded-sm shadow-sm card bg-primary h-100">
                <div class="px-3 py-3 card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="mb-0 font-roboto font-weight-bold">{{ number_format($totalStockCount) }} pcs</h5>
                            <small class="d-block">Total Warehouse Stock Count</small>
                            <small style="opacity: 0.85;">All tracked products currently in stock</small>
                        </div>
                        <div>
                            <i data-feather="package" class="feather-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4 mb-3">
            <div class="text-white rounded-sm shadow-sm card bg-info h-100">
                <div class="px-3 py-3 card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="mb-0 font-roboto font-weight-bold">{!! $totalPurchaseValue !!}</h5>
                            <small class="d-block">Total Stock Purchase Value</small>
                            <small style="opacity: 0.85;">Valued at average purchase cost</small>
                        </div>
                        <div>
                            <i data-feather="shopping-cart" class="feather-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4 mb-3">
            <div class="text-white rounded-sm shadow-sm card bg-success h-100">
                <div class="px-3 py-3 card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="mb-0 font-roboto font-weight-bold">{!! $totalSellValue !!}</h5>
                            <small class="d-block">Total Stock Sell Value</small>
                            <small style="opacity: 0.85;">Potential revenue at selling price</small>
                        </div>
                        <div>
                            <i data-feather="dollar-sign" class="feather-2x"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Period Statistics KPI Cards -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="kpi-card p-3 shadow-sm h-100" style="border-left: 4px solid #3b82f6 !important;">
                <span class="text-muted small d-block">Purchase Orders (POs)</span>
                <h4 class="font-roboto font-weight-bold mb-0 mt-1 text-primary">{{ number_format($periodStats['count']) }}</h4>
                <small class="text-muted">
                    {{ $showAll ? 'All time records' : (\Carbon\Carbon::parse($startDate)->format('M d') . ' — ' . \Carbon\Carbon::parse($endDate)->format('M d, Y')) }}
                </small>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="kpi-card p-3 shadow-sm h-100" style="border-left: 4px solid #8b5cf6 !important;">
                <span class="text-muted small d-block">Unique Products Purchased</span>
                <h4 class="font-roboto font-weight-bold mb-0 mt-1" style="color: #8b5cf6;">{{ number_format($periodStats['unique_products']) }}</h4>
                <small class="text-muted">Distinct products bought in period</small>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="kpi-card p-3 shadow-sm h-100" style="border-left: 4px solid #10b981 !important;">
                <span class="text-muted small d-block">Total Units Purchased</span>
                <h4 class="font-roboto font-weight-bold mb-0 mt-1 text-success">{{ number_format($periodStats['total_qty']) }} <small class="text-muted" style="font-size: 13px;">pcs</small></h4>
                <small class="text-muted">Physical stock added to inventory</small>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="kpi-card p-3 shadow-sm h-100" style="border-left: 4px solid #f59e0b !important;">
                <span class="text-muted small d-block">Total Purchase Value</span>
                <h4 class="font-roboto font-weight-bold mb-0 mt-1 text-dark">{!! theMoney($periodStats['total_amount']) !!}</h4>
                <small class="text-muted">
                    Paid: <strong class="text-success">{!! theMoney($periodStats['total_paid']) !!}</strong> |
                    Due: <strong class="text-danger">{!! theMoney($periodStats['total_due']) !!}</strong>
                </small>
            </div>
        </div>
    </div>

    <!-- Purchase Monthly Breakdown (Max 3 Months: Current & Previous 2) -->
    <div class="card shadow-sm border mb-4" style="background: #ffffff;">
        <div class="card-header p-3 bg-light border-bottom d-flex justify-content-between align-items-center flex-wrap" style="gap: 8px;">
            <h5 class="mb-0 font-weight-bold text-dark">
                <i class="fa fa-calendar text-primary mr-2"></i> Purchase Monthly Breakdown
            </h5>
            <span class="text-muted small">Latest 3 months (current &amp; previous 2) — orders, units, bill totals &amp; payments</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-bordered mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th style="min-width: 160px;">Month</th>
                            <th class="text-center" style="width: 120px;">PO Count</th>
                            <th class="text-center" style="width: 150px;">Total Quantity</th>
                            <th class="text-right" style="width: 180px;">Total Purchase Value</th>
                            <th class="text-right" style="width: 160px;">Paid Amount</th>
                            <th class="text-right" style="width: 160px;">Due Amount</th>
                            <th class="text-center no-print" style="width: 120px;">Filter Month</th>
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
                                <td class="text-center font-roboto font-weight-bold">{{ number_format($m['count']) }}</td>
                                <td class="text-center font-roboto font-weight-bold">{{ number_format($m['total_qty']) }} pcs</td>
                                <td class="text-right font-roboto font-weight-bold text-dark">{!! theMoney($m['total_amount']) !!}</td>
                                <td class="text-right font-roboto font-weight-bold text-success">{!! theMoney($m['total_paid']) !!}</td>
                                <td class="text-right font-roboto font-weight-bold {{ $m['total_due'] > 0 ? 'text-danger' : 'text-muted' }}">{!! theMoney($m['total_due']) !!}</td>
                                <td class="text-center no-print">
                                    <a href="{{ route('admin.purchases.index', array_filter(['month' => $m['month'], 'supplier_id' => $supplierId])) }}" class="btn btn-outline-primary btn-xs font-weight-bold">
                                        <i class="fa fa-filter mr-1"></i> View Month
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No purchases recorded in the last 3 months.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot style="background-color: #f1f5f9; border-top: 2px solid #94a3b8;">
                        <tr>
                            <th class="font-weight-bold text-dark">3-Month Total Summation:</th>
                            <th class="text-center font-roboto font-weight-bold text-dark">{{ number_format($monthTotals['count']) }}</th>
                            <th class="text-center font-roboto font-weight-bold text-dark">{{ number_format($monthTotals['total_qty']) }} pcs</th>
                            <th class="text-right font-roboto font-weight-bold text-dark">{!! theMoney($monthTotals['total_amount']) !!}</th>
                            <th class="text-right font-roboto font-weight-bold text-success">{!! theMoney($monthTotals['total_paid']) !!}</th>
                            <th class="text-right font-roboto font-weight-bold text-danger">{!! theMoney($monthTotals['total_due']) !!}</th>
                            <th class="no-print"></th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <!-- Product Purchase Summary for Selected Period -->
    <div class="card shadow-sm border mb-4" style="background: #ffffff;">
        <div class="card-header p-3 bg-light border-bottom d-flex justify-content-between align-items-center flex-wrap" style="gap: 12px;">
            <h5 class="mb-0 font-weight-bold text-dark">
                <i class="fa fa-cubes text-primary mr-1"></i> Product Purchase Summary
                <span class="badge badge-light-primary text-primary ml-2 font-weight-normal" style="font-size: 13px;">
                    @if($showAll)
                        All Time
                    @else
                        {{ \Carbon\Carbon::parse($startDate)->format('M d, Y') }} — {{ \Carbon\Carbon::parse($endDate)->format('M d, Y') }}
                    @endif
                </span>
            </h5>
            <div class="no-print">
                <form method="GET" action="{{ route('admin.purchases.index') }}" class="form-inline d-flex align-items-center flex-wrap" style="gap: 8px;">
                    <div class="form-group mb-0">
                        <label for="filter_month_summary" class="mr-2 small font-weight-bold text-muted">Month:</label>
                        <input id="filter_month_summary" type="month" name="month" class="form-control form-control-sm" style="height: 32px;" value="{{ $selectedMonth }}" onchange="this.form.submit()">
                    </div>
                    <div class="form-group mb-0">
                        <label for="start_d" class="mx-1 small font-weight-bold text-muted">From:</label>
                        <input id="start_d" type="date" name="start_d" class="form-control form-control-sm" style="height: 32px;" value="{{ $startDate }}">
                    </div>
                    <div class="form-group mb-0">
                        <label for="end_d" class="mx-1 small font-weight-bold text-muted">To:</label>
                        <input id="end_d" type="date" name="end_d" class="form-control form-control-sm" style="height: 32px;" value="{{ $endDate }}">
                    </div>
                    <div class="form-group mb-0">
                        <select name="supplier_id" class="form-control form-control-sm" style="height: 32px; max-width: 180px;">
                            <option value="">-- All Suppliers --</option>
                            @foreach($suppliers as $sup)
                                <option value="{{ $sup->id }}" {{ (int) $supplierId === (int) $sup->id ? 'selected' : '' }}>
                                    {{ $sup->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                    <a href="{{ route('admin.purchases.index', array_filter(['all' => 1, 'supplier_id' => $supplierId])) }}" class="btn btn-outline-info btn-sm font-weight-bold">All Time</a>
                    <a href="{{ route('admin.purchases.index') }}" class="btn btn-light border btn-sm" title="Reset to Current Month">
                        <i class="fa fa-refresh"></i>
                    </a>
                </form>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-bordered mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th style="width: 50px;">#</th>
                            <th style="width: 110px;">SKU</th>
                            <th>Product Name</th>
                            <th class="text-right" style="width: 150px;">Avg Purchase Price</th>
                            <th class="text-center" style="width: 130px;">Qty Purchased</th>
                            <th class="text-center" style="width: 100px;">POs</th>
                            <th class="text-right" style="width: 170px;">Total Cost</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($productSummary as $index => $product)
                            <tr>
                                <td class="text-muted font-roboto">{{ $index + 1 }}</td>
                                <td class="font-roboto font-weight-bold text-muted">{{ $product['sku'] }}</td>
                                <td>
                                    <a href="{{ route('admin.products.edit', $product['edit_id']) }}" target="_blank" class="font-weight-bold text-dark">
                                        {{ $product['product_name'] }}
                                    </a>
                                </td>
                                <td class="text-right font-roboto text-muted">{!! theMoney($product['avg_price']) !!}</td>
                                <td class="text-center font-roboto font-weight-bold text-dark">{{ number_format($product['total_qty']) }} pcs</td>
                                <td class="text-center font-roboto">
                                    <span class="badge badge-light border px-2 py-1 font-weight-bold">{{ $product['po_count'] }}</span>
                                </td>
                                <td class="text-right font-roboto font-weight-bold text-dark">{!! theMoney($product['total_cost']) !!}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No purchased product records found for this period.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot style="background-color: #f1f5f9; border-top: 2px solid #94a3b8;">
                        <tr>
                            <th colspan="4" class="font-weight-bold text-dark">
                                Period Summation ({{ $productSummary->count() }} {{ \Illuminate\Support\Str::plural('product', $productSummary->count()) }}):
                            </th>
                            <th class="text-center font-roboto font-weight-bold text-dark">{{ number_format($periodStats['total_qty']) }} pcs</th>
                            <th class="text-center font-roboto font-weight-bold text-dark">{{ number_format($periodStats['count']) }} POs</th>
                            <th class="text-right font-roboto font-weight-bold text-dark">{!! theMoney($periodStats['total_amount']) !!}</th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <!-- Purchase Vouchers History (Interactive DataTable) -->
    <div class="mb-5 rounded-sm shadow-sm card border">
        <div class="p-3 card-header bg-light border-bottom d-flex justify-content-between align-items-center flex-wrap" style="gap: 12px;">
            <div class="d-flex align-items-center flex-wrap" style="gap: 12px;">
                <h5 class="mb-0 font-weight-bold text-dark">
                    <i class="fa fa-shopping-bag text-primary mr-1"></i> Purchase History (Vouchers)
                </h5>
                <div class="d-flex align-items-center no-print" style="gap: 6px;">
                    <label for="filter-purchase-month" class="mb-0 text-muted small font-weight-bold">Month:</label>
                    <input type="month" id="filter-purchase-month" class="form-control form-control-sm" style="width: 155px; height: 32px;" value="{{ $selectedMonth ?? '' }}">
                    <button type="button" id="clear-month-btn" class="btn btn-outline-secondary btn-xs" title="Show All Purchases">
                        <i class="fa fa-times mr-1"></i> All
                    </button>
                </div>
            </div>
            <div class="d-flex align-items-center no-print" style="gap: 8px;">
                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">
                    <i class="fa fa-print mr-1"></i> Print Table
                </button>
                <a href="{{ route('admin.purchases.create') }}" class="btn btn-primary btn-sm d-flex align-items-center justify-content-center">
                    <i data-feather="plus"></i> Add Purchase
                </a>
            </div>
        </div>
        <div class="p-3 card-body">
            <div class="table-responsive">
                <table class="table table-striped table-bordered mb-0" id="purchases-table">
                    <thead>
                        <tr>
                            <th style="width: 70px;">ID</th>
                            <th style="width: 120px;">Date</th>
                            <th style="width: 100px;">Products</th>
                            <th style="width: 170px;">Total Bill / Due</th>
                            <th>Supplier</th>
                            <th style="width: 140px;">Admin</th>
                            <th style="width: 110px;">Actions</th>
                        </tr>
                    </thead>
                    <tfoot style="background-color: #f8fafc; border-top: 2px solid #cbd5e1;">
                        <tr>
                            <th colspan="2" id="footer-count" class="font-weight-bold text-dark">Total: —</th>
                            <th id="footer-products" class="font-weight-bold text-dark">—</th>
                            <th id="footer-amount" class="font-weight-bold text-dark font-roboto">—</th>
                            <th colspan="3" id="footer-summary" class="font-roboto text-muted small">—</th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ cdnAsset('datatables.js', 'assets/js/datatables.js') }}" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script src="{{ cdnAsset('datatables.js-bootstrap5', 'assets/js/datatables-bootstrap5.js') }}" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script src="{{ cdnAsset('select2.js', 'assets/js/select2.js') }}" crossorigin="anonymous" referrerpolicy="no-referrer"></script>

<script>
function confirmDelete(purchaseId) {
    if (confirm('Are you sure you want to delete this purchase record? This will revert stock changes and cannot be undone.')) {
        var form = document.createElement('form');
        form.method = 'POST';
        form.action = '{{ route("admin.purchases.index") }}/' + purchaseId;

        var csrfToken = document.createElement('input');
        csrfToken.type = 'hidden';
        csrfToken.name = '_token';
        csrfToken.value = '{{ csrf_token() }}';

        var methodField = document.createElement('input');
        methodField.type = 'hidden';
        methodField.name = '_method';
        methodField.value = 'DELETE';

        form.appendChild(csrfToken);
        form.appendChild(methodField);
        document.body.appendChild(form);
        form.submit();
    }
}

$(document).ready(function() {
    var table = $('#purchases-table').DataTable({
        processing: true,
        serverSide: true,
        ajax: {
            url: '{{ route("api.purchases") }}',
            data: function(d) {
                d.month = $('#filter-purchase-month').val();
            }
        },
        columns: [
            {data: 'id', name: 'id'},
            {data: 'formatted_date', name: 'purchase_date'},
            {data: 'products_count', name: 'products_count'},
            {data: 'formatted_amount', name: 'total_amount'},
            {data: 'supplier_display', name: 'supplier_name'},
            {data: 'admin_display', name: 'admin.name'},
            {data: 'actions', name: 'actions', orderable: false, searchable: false}
        ],
        order: [[0, 'desc']],
        pageLength: 25,
        lengthMenu: [[10, 25, 50, 100, 250, 500], [10, 25, 50, 100, 250, 500]],
        language: {
            processing: '<div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div>'
        },
        drawCallback: function() {
            var json = table.ajax.json();
            if (json && json.aggregation) {
                var agg = json.aggregation;
                var countText = 'Total: ' + agg.total_records + ' POs';
                var selectedMonth = $('#filter-purchase-month').val();
                if (selectedMonth) {
                    countText += ' (' + selectedMonth + ')';
                }
                $('#footer-count').html('<strong>' + countText + '</strong>');

                var amountText = '<span class="text-dark font-weight-bold">৳' + Number(agg.total_amount).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + '</span>';
                $('#footer-amount').html(amountText);

                var summaryHtml = '<span class="text-success font-weight-bold mr-2">Paid: ৳' + Number(agg.total_paid).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + '</span>';
                if (agg.total_due > 0) {
                    summaryHtml += '<span class="text-danger font-weight-bold">Due: ৳' + Number(agg.total_due).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + '</span>';
                }
                $('#footer-summary').html(summaryHtml);
            }
        }
    });

    $('#filter-purchase-month').on('change', function() {
        table.ajax.reload();
    });

    $('#clear-month-btn').on('click', function() {
        $('#filter-purchase-month').val('');
        table.ajax.reload();
    });
});
</script>
@endpush

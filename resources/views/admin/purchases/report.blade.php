@extends('layouts.light.master')

@section('title', 'Monthly Purchase & Product Report')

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
            #print-purchase-report-header {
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
    <h3>Purchase Product Report</h3>
@endsection

@section('breadcrumb-items')
    <li class="breadcrumb-item"><a href="{{ route('admin.purchases.index') }}">Purchases</a></li>
    <li class="breadcrumb-item active">Monthly Product Report</li>
@endsection

@section('breadcrumb-right')
    <div class="d-flex align-items-center flex-wrap no-print" style="gap: 8px;">
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">
            <i class="fa fa-print mr-1"></i> Print Report
        </button>
        <a href="{{ route('admin.purchases.create') }}" class="btn btn-primary btn-sm font-weight-bold">
            <i class="fa fa-plus mr-1"></i> Add Purchase
        </a>
        <a href="{{ route('admin.purchases.index') }}" class="btn btn-outline-primary btn-sm">
            <i class="fa fa-list mr-1"></i> Purchase History
        </a>
        <a href="{{ route('admin.purchase-returns.index') }}" class="btn btn-outline-warning btn-sm font-weight-bold text-dark">
            <i class="fa fa-reply-all mr-1"></i> Purchase Returns
        </a>
        <a href="{{ route('admin.reports.products') }}" class="btn btn-outline-info btn-sm font-weight-bold">
            <i class="fa fa-cubes mr-1"></i> All Products Report
        </a>
    </div>
@endsection

@section('content')
<!-- Print Header (Visible only on print) -->
<div id="print-purchase-report-header" style="display: none;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start;">
        <div>
            <h2 style="margin: 0; font-size: 22px; font-weight: bold; color: #1e293b;">Purchase Report — Monthly &amp; Product Summary</h2>
            <div style="font-size: 13px; color: #64748b; margin-top: 4px;">
                Purchased products, quantities, average purchase price, supplier bills &amp; payments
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
    <div style="margin-top: 15px; padding: 10px; background: #f8fafc; border: 1px solid #cbd5e1; display: flex; justify-content: space-between; font-size: 13px;">
        <span><strong>Purchase Orders:</strong> {{ number_format($periodStats['count']) }}</span>
        <span><strong>Unique Products:</strong> {{ number_format($periodStats['unique_products']) }}</span>
        <span><strong>Total Units Purchased:</strong> {{ number_format($periodStats['total_qty']) }} pcs</span>
        <span><strong>Total Cost:</strong> {!! theMoney($periodStats['total_amount']) !!}</span>
    </div>
</div>

<div class="container-fluid mb-5 pb-5">
    <!-- Statistics for Selected Period KPI Cards -->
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
                <span class="text-muted small d-block">Unique Products</span>
                <h4 class="font-roboto font-weight-bold mb-0 mt-1" style="color: #8b5cf6;">{{ number_format($periodStats['unique_products']) }}</h4>
                <small class="text-muted">Distinct products purchased</small>
            </div>
        </div>
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="kpi-card p-3 shadow-sm h-100" style="border-left: 4px solid #10b981 !important;">
                <span class="text-muted small d-block">Total Units Purchased</span>
                <h4 class="font-roboto font-weight-bold mb-0 mt-1 text-success">{{ number_format($periodStats['total_qty']) }} <small class="text-muted" style="font-size: 13px;">pcs</small></h4>
                <small class="text-muted">Physical stock added in period</small>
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

    <!-- Monthly Breakdown Card & Table -->
    <div class="card shadow-sm border mb-4" style="background: #ffffff;">
        <div class="card-header p-3 bg-light border-bottom d-flex justify-content-between align-items-center flex-wrap" style="gap: 8px;">
            <h5 class="mb-0 font-weight-bold text-dark">
                <i class="fa fa-calendar text-primary mr-2"></i> Purchase Monthly Breakdown
            </h5>
            <span class="text-muted small">Latest 3 months (current &amp; previous 2) — orders, quantities, bill totals &amp; payments</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-bordered mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th style="min-width: 160px;">Month</th>
                            <th class="text-center" style="width: 120px;">PO Count</th>
                            <th class="text-center" style="width: 150px;">Total Quantity (Units)</th>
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
                                    <a href="{{ route('admin.purchases.report', array_filter(['month' => $m['month'], 'supplier_id' => $supplierId])) }}" class="btn btn-outline-primary btn-xs font-weight-bold">
                                        <i class="fa fa-filter mr-1"></i> View Month
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No monthly purchase records found.</td>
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
                <i class="fa fa-cubes text-primary mr-1"></i>
                Product Purchase Summary
                <span class="badge badge-light-primary text-primary ml-2 font-weight-normal" style="font-size: 13px;">
                    @if($showAll)
                        All Time
                    @else
                        {{ \Carbon\Carbon::parse($startDate)->format('M d, Y') }} — {{ \Carbon\Carbon::parse($endDate)->format('M d, Y') }}
                    @endif
                </span>
            </h5>
            <div class="no-print">
                <form method="GET" action="{{ route('admin.purchases.report') }}" class="form-inline d-flex align-items-center flex-wrap" style="gap: 8px;">
                    <div class="form-group mb-0">
                        <label for="filter_month" class="mr-2 small font-weight-bold text-muted">Month:</label>
                        <input id="filter_month" type="month" name="month" class="form-control form-control-sm" style="height: 32px;" value="{{ $selectedMonth }}" onchange="this.form.submit()">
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
                        <select name="supplier_id" class="form-control form-control-sm" style="height: 32px; max-width: 190px;">
                            <option value="">-- All Suppliers --</option>
                            @foreach($suppliers as $sup)
                                <option value="{{ $sup->id }}" {{ (int) $supplierId === (int) $sup->id ? 'selected' : '' }}>
                                    {{ $sup->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                    <a href="{{ route('admin.purchases.report', array_filter(['all' => 1, 'supplier_id' => $supplierId])) }}" class="btn btn-outline-info btn-sm font-weight-bold">All Time</a>
                    <a href="{{ route('admin.purchases.report') }}" class="btn btn-light border btn-sm" title="Reset Filters">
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
                            <th class="text-right" style="width: 140px;">Avg Purchase Price</th>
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

    <!-- Purchase Orders in Period (Collapsible) -->
    <div class="card shadow-sm border mb-4" style="background: #ffffff;">
        <div class="card-header p-3 bg-light border-bottom d-flex justify-content-between align-items-center flex-wrap" style="gap: 8px;">
            <h5 class="mb-0 font-weight-bold text-dark">
                <i class="fa fa-shopping-bag text-muted mr-1"></i> Purchase Orders in Period
                <span class="badge badge-light border ml-1 text-muted" style="font-size: 12px;">{{ $purchases->count() }} POs</span>
            </h5>
            <button class="btn btn-outline-secondary btn-sm no-print" type="button" data-toggle="collapse" data-target="#purchaseOrdersList" aria-expanded="false" aria-controls="purchaseOrdersList">
                <i class="fa fa-chevron-down mr-1"></i> Toggle Purchase Orders
            </button>
        </div>
        <div class="collapse" id="purchaseOrdersList">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-bordered mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th style="width: 110px;">Date</th>
                                <th style="width: 130px;">PO / Invoice #</th>
                                <th>Supplier</th>
                                <th class="text-center" style="width: 130px;">Items / Qty</th>
                                <th class="text-right" style="width: 140px;">Total Amount</th>
                                <th class="text-right" style="width: 130px;">Paid / Due</th>
                                <th class="text-center no-print" style="width: 100px;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($purchases as $po)
                                @php $poQty = (int) $po->productPurchases->sum('quantity'); @endphp
                                <tr>
                                    <td class="font-roboto font-weight-bold text-muted">{{ $po->purchase_date->format('M d, Y') }}</td>
                                    <td class="font-roboto font-weight-bold">
                                        <a href="{{ route('admin.purchases.show', $po) }}" class="text-primary">
                                            {{ $po->invoice_number ?: ('PO-#'.$po->id) }}
                                        </a>
                                    </td>
                                    <td>
                                        @if($po->supplier)
                                            <a href="{{ route('admin.suppliers.show', $po->supplier) }}" class="font-weight-bold text-dark">{{ $po->supplier->name }}</a>
                                        @else
                                            <span class="text-dark">{{ $po->supplier_name ?: '—' }}</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <span class="badge badge-light border text-dark">{{ $po->productPurchases->count() }} items</span>
                                        <div class="small text-muted">{{ number_format($poQty) }} pcs</div>
                                    </td>
                                    <td class="text-right font-roboto font-weight-bold text-dark">{!! theMoney($po->total_amount) !!}</td>
                                    <td class="text-right font-roboto small">
                                        <div class="text-success">Paid: {!! theMoney($po->paid_amount) !!}</div>
                                        @if($po->due_amount > 0)
                                            <div class="text-danger font-weight-bold">Due: {!! theMoney($po->due_amount) !!}</div>
                                        @endif
                                    </td>
                                    <td class="text-center no-print">
                                        <a href="{{ route('admin.purchases.show', $po) }}" class="btn btn-outline-info btn-xs" title="View"><i class="fa fa-eye"></i></a>
                                        <a href="{{ route('admin.purchases.edit', $po) }}" class="btn btn-outline-warning btn-xs" title="Edit"><i class="fa fa-edit"></i></a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">No purchase orders found for this period.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

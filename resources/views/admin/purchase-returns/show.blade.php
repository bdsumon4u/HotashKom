@extends('layouts.light.master')

@section('title', 'Purchase Return ' . ($purchaseReturn->return_number ?: ('#'.$purchaseReturn->id)))

@section('breadcrumb-title')
    <h3>Purchase Return Details</h3>
@endsection

@section('breadcrumb-items')
    <li class="breadcrumb-item"><a href="{{ route('admin.purchases.index') }}">Purchases</a></li>
    <li class="breadcrumb-item"><a href="{{ route('admin.purchase-returns.index') }}">Purchase Returns</a></li>
    <li class="breadcrumb-item active">{{ $purchaseReturn->return_number ?: ('#'.$purchaseReturn->id) }}</li>
@endsection

@section('breadcrumb-right')
    <div class="d-flex align-items-center flex-wrap no-print" style="gap: 8px;">
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">
            <i class="fa fa-print mr-1"></i> Print Voucher
        </button>
        <a href="{{ route('admin.purchase-returns.edit', $purchaseReturn) }}" class="btn btn-warning btn-sm font-weight-bold text-dark">
            <i class="fa fa-edit mr-1"></i> Edit
        </a>
        <form action="{{ route('admin.purchase-returns.destroy', $purchaseReturn) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete this purchase return? Warehouse stock, supplier due, and accounting ledger will be reverted.');">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger btn-sm">
                <i class="fa fa-trash mr-1"></i> Delete
            </button>
        </form>
        <a href="{{ route('admin.purchase-returns.index') }}" class="btn btn-primary btn-sm">
            <i class="fa fa-list mr-1"></i> All Returns
        </a>
    </div>
@endsection

@section('content')
<!-- Print Header -->
<div id="print-return-header" style="display: none;">
    <div style="display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #000; padding-bottom: 12px; margin-bottom: 18px;">
        <div>
            <h2 style="margin: 0; font-size: 22px; font-weight: bold;">Purchase Return / Debit Note</h2>
            <div style="font-size: 13px; color: #555; margin-top: 4px;">
                Voucher: <strong>{{ $purchaseReturn->return_number ?: ('PR-#'.$purchaseReturn->id) }}</strong>
            </div>
        </div>
        <div style="text-align: right; font-size: 12px; color: #555;">
            <div><strong>Return Date:</strong> {{ $purchaseReturn->return_date->format('M d, Y') }}</div>
            <div><strong>Printed:</strong> {{ now()->format('M d, Y h:i A') }}</div>
        </div>
    </div>
</div>

<div class="container-fluid pb-5 mb-5" style="padding-bottom: 80px;">
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show shadow-sm no-print" role="alert">
            <i class="fa fa-check-circle mr-1"></i> {{ session('success') }}
            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
    @endif

    <div class="row">
        <!-- Return Summary Card -->
        <div class="col-lg-6 mb-4">
            <div class="card shadow-sm h-100 border bg-white">
                <div class="card-header p-3 bg-primary text-white">
                    <h5 class="mb-0">
                        Return Summary
                        <span class="badge badge-light text-dark ml-2">{{ $purchaseReturn->return_number ?: ('#'.$purchaseReturn->id) }}</span>
                    </h5>
                </div>
                <div class="card-body p-3">
                    <table class="table table-borderless table-sm mb-0">
                        <tr>
                            <th style="width: 170px;">Return Date:</th>
                            <td class="font-weight-bold">{{ $purchaseReturn->return_date->format('d M Y') }}</td>
                        </tr>
                        <tr>
                            <th>Supplier:</th>
                            <td>
                                @if($purchaseReturn->supplier)
                                    <a href="{{ route('admin.suppliers.show', $purchaseReturn->supplier) }}" class="font-weight-bold text-primary">
                                        {{ $purchaseReturn->supplier->name }}
                                    </a>
                                    @if($purchaseReturn->supplier->phone)
                                        <span class="text-muted small">({{ $purchaseReturn->supplier->phone }})</span>
                                    @endif
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <th>Linked Purchase:</th>
                            <td>
                                @if($purchaseReturn->purchase)
                                    <a href="{{ route('admin.purchases.show', $purchaseReturn->purchase) }}" class="font-weight-bold text-info">
                                        {{ $purchaseReturn->purchase->invoice_number ?: ('PO-#'.$purchaseReturn->purchase->id) }}
                                    </a>
                                @else
                                    <span class="text-muted">General Supplier Return</span>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <th>Reference:</th>
                            <td>{{ $purchaseReturn->reference ?: '—' }}</td>
                        </tr>
                        <tr>
                            <th>Total Items / Qty:</th>
                            <td>
                                <span class="badge badge-info">{{ $purchaseReturn->items->count() }} {{ \Illuminate\Support\Str::plural('product', $purchaseReturn->items->count()) }}</span>
                                <span class="badge badge-light border text-dark">{{ $purchaseReturn->items->sum('quantity') }} pcs</span>
                            </td>
                        </tr>
                        <tr>
                            <th>Created By:</th>
                            <td>{{ $purchaseReturn->admin?->name ?? 'System' }}</td>
                        </tr>
                        <tr>
                            <th>Created At:</th>
                            <td>{{ $purchaseReturn->created_at->format('d M Y h:i A') }}</td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>

        <!-- Financial & Settlement Card -->
        <div class="col-lg-6 mb-4">
            <div class="card shadow-sm h-100 border bg-white">
                <div class="card-header p-3 bg-secondary text-white">
                    <h5 class="mb-0">Financial &amp; Supplier Settlement</h5>
                </div>
                <div class="card-body p-3">
                    <table class="table table-borderless table-sm mb-3">
                        <tr>
                            <th style="width: 210px;">Total Return Value:</th>
                            <td class="font-roboto font-weight-bold text-dark" style="font-size: 16px;">{!! theMoney($purchaseReturn->total_amount) !!}</td>
                        </tr>
                        <tr>
                            <th>Cash / Bank Refund Received:</th>
                            <td class="font-roboto font-weight-bold text-success">
                                {!! theMoney($purchaseReturn->refund_amount) !!}
                                @if($purchaseReturn->refund_amount > 0 && $purchaseReturn->refundAccount)
                                    <span class="badge badge-light border text-dark ml-1">Into: {{ $purchaseReturn->refundAccount->name }}</span>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <th>Deducted from Supplier Due:</th>
                            <td class="font-roboto font-weight-bold text-primary" style="font-size: 16px;">{!! theMoney($purchaseReturn->due_adjusted) !!}</td>
                        </tr>
                    </table>

                    <div class="border-top pt-2">
                        <strong class="small text-muted d-block mb-1">Notes / Reason:</strong>
                        <div class="p-2 bg-light border rounded text-dark">
                            {{ $purchaseReturn->notes ?: 'No additional notes recorded.' }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Returned Products Table -->
    <div class="card shadow-sm border mb-4 bg-white">
        <div class="card-header p-3 bg-info text-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="fa fa-cubes mr-1"></i> Returned Products Breakdown</h5>
            <span class="badge badge-light text-dark">{{ $purchaseReturn->items->count() }} Items</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-hover mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th style="width: 50px;">#</th>
                            <th>Product Name</th>
                            <th style="width: 120px;">SKU</th>
                            <th class="text-right" style="width: 150px;">Return Price</th>
                            <th class="text-center" style="width: 120px;">Qty Returned</th>
                            <th class="text-right" style="width: 170px;">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($purchaseReturn->items as $index => $item)
                            @php
                                $product = $item->product;
                                $productName = $product
                                    ? ($product->parent ? $product->parent->name.' ['.$product->name.']' : $product->name)
                                    : 'Product #'.$item->product_id;
                            @endphp
                            <tr>
                                <td class="text-muted font-roboto">{{ $index + 1 }}</td>
                                <td>
                                    @if($product)
                                        <a href="{{ route('admin.products.edit', $product->parent_id ?: $product->id) }}" target="_blank" class="font-weight-bold text-dark">
                                            {{ $productName }}
                                        </a>
                                    @else
                                        <span class="font-weight-bold text-dark">{{ $productName }}</span>
                                    @endif
                                </td>
                                <td class="font-roboto text-muted">{{ $product?->sku ?? '—' }}</td>
                                <td class="text-right font-roboto">{!! theMoney($item->price) !!}</td>
                                <td class="text-center font-roboto font-weight-bold">{{ number_format($item->quantity) }} pcs</td>
                                <td class="text-right font-roboto font-weight-bold text-dark">{!! theMoney($item->subtotal) !!}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot style="background-color: #f1f5f9; border-top: 2px solid #94a3b8;">
                        <tr>
                            <th colspan="4" class="text-right font-weight-bold text-dark">Total Return Amount:</th>
                            <th class="text-center font-roboto font-weight-bold text-dark">{{ number_format($purchaseReturn->items->sum('quantity')) }} pcs</th>
                            <th class="text-right font-roboto font-weight-bold text-primary" style="font-size: 16px;">{!! theMoney($purchaseReturn->total_amount) !!}</th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    @if($journalEntry)
        <div class="card shadow-sm border mb-4 bg-white">
            <div class="card-header p-3 bg-light border-bottom d-flex justify-content-between align-items-center">
                <h5 class="mb-0 font-weight-bold text-dark">
                    <i class="fa fa-book text-primary mr-1"></i> Linked Accounting Journal Entry
                    <span class="badge badge-light-primary text-primary ml-2 font-roboto">{{ $journalEntry->entry_number }}</span>
                </h5>
                <span class="text-muted small">{{ $journalEntry->entry_date->format('M d, Y') }}</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-bordered mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th>Account</th>
                                <th>Notes</th>
                                <th class="text-right" style="width: 160px;">Debit (Dr)</th>
                                <th class="text-right" style="width: 160px;">Credit (Cr)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($journalEntry->items as $jItem)
                                <tr>
                                    <td>
                                        @if($jItem->account)
                                            <a href="{{ route('admin.accounting.accounts.show', $jItem->account) }}" class="font-weight-bold text-dark">
                                                [{{ strtoupper($jItem->account->type) }}] {{ $jItem->account->name }} ({{ $jItem->account->code }})
                                            </a>
                                        @else
                                            <span class="text-muted">Unknown Account</span>
                                        @endif
                                    </td>
                                    <td class="text-muted small">{{ $jItem->notes ?? '—' }}</td>
                                    <td class="text-right font-roboto font-weight-bold text-primary">
                                        {!! $jItem->debit > 0 ? theMoney($jItem->debit) : '—' !!}
                                    </td>
                                    <td class="text-right font-roboto font-weight-bold text-danger">
                                        {!! $jItem->credit > 0 ? theMoney($jItem->credit) : '—' !!}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection

@push('css')
<style>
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
    #print-return-header {
        display: block !important;
    }
    .card {
        border: 1px solid #ddd !important;
        box-shadow: none !important;
        margin-bottom: 15px !important;
    }
    table {
        width: 100% !important;
        border-collapse: collapse !important;
    }
    th, td {
        border-color: #cbd5e1 !important;
        color: #000 !important;
    }
}
</style>
@endpush

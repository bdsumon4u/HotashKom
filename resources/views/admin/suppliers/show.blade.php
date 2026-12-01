@extends('layouts.light.master')

@section('title', 'Supplier Ledger: ' . $supplier->name)

@section('breadcrumb-title')
    <h3>Supplier Ledger</h3>
@endsection

@section('breadcrumb-items')
    <li class="breadcrumb-item">Purchases</li>
    <li class="breadcrumb-item"><a href="{{ route('admin.suppliers.index') }}">Suppliers</a></li>
    <li class="breadcrumb-item active">{{ $supplier->name }}</li>
@endsection

@section('breadcrumb-right')
    <div class="d-flex align-items-center" style="gap: 8px;">
        <button type="button" class="btn btn-success btn-sm" data-toggle="modal" data-target="#paySupplierModal">
            <i class="fa fa-money mr-1"></i> Disburse Payment
        </button>
        <a href="{{ route('admin.purchase-returns.create', ['supplier_id' => $supplier->id]) }}" class="btn btn-warning btn-sm font-weight-bold text-dark">
            <i class="fa fa-reply-all mr-1"></i> Return Products
        </a>
        <a href="{{ route('admin.purchases.create') }}" class="btn btn-primary btn-sm">
            <i class="fa fa-shopping-cart mr-1"></i> New Purchase
        </a>
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">
            <i class="fa fa-print mr-1"></i> Print Statement
        </button>
    </div>
@endsection

@section('content')
<div class="container-fluid mb-5">
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="close" data-dismiss="alert" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
    @endif

    <!-- Supplier Overview Cards -->
    <div class="row mb-4">
        <div class="col-md-3 mb-3">
            <div class="card h-100 shadow-sm border-left-primary">
                <div class="card-body p-3">
                    <span class="text-muted small">Supplier Details</span>
                    <h5 class="font-weight-bold mb-1">{{ $supplier->name }}</h5>
                    @if($supplier->company_name)
                        <div class="text-muted small"><i class="fa fa-building mr-1"></i>{{ $supplier->company_name }}</div>
                    @endif
                    @if($supplier->phone)
                        <div class="small"><i class="fa fa-phone mr-1"></i>{{ $supplier->phone }}</div>
                    @endif
                    @if($supplier->email)
                        <div class="small"><i class="fa fa-envelope mr-1"></i>{{ $supplier->email }}</div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card h-100 shadow-sm border-left-info">
                <div class="card-body p-3">
                    <span class="text-muted small">Total Purchased</span>
                    <h4 class="font-roboto font-weight-bold mb-0">{!! theMoney($supplier->purchases->sum('total_amount')) !!}</h4>
                    <small class="text-muted">Total {{ count($supplier->purchases) }} purchase orders</small>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card h-100 shadow-sm border-left-warning">
                <div class="card-body p-3">
                    <span class="text-muted small">Purchase Returns</span>
                    <h4 class="font-roboto font-weight-bold mb-0 text-warning">{!! theMoney($supplier->purchaseReturns->sum('total_amount')) !!}</h4>
                    <small class="text-muted">Due Adjusted: {!! theMoney($supplier->purchaseReturns->sum('due_adjusted')) !!}</small>
                </div>
            </div>
        </div>
        <div class="col-md-3 mb-3">
            <div class="card h-100 shadow-sm border-left-danger">
                <div class="card-body p-3">
                    <span class="text-muted small">Current Outstanding Due</span>
                    <h4 class="font-roboto font-weight-bold mb-0 {{ $supplier->current_due > 0 ? 'text-danger' : 'text-success' }}">
                        {!! theMoney($supplier->current_due) !!}
                    </h4>
                    <small class="text-muted">
                        @if($supplier->current_due < 0)
                            Advance / Credit with Supplier |
                        @endif
                        Opening: {!! theMoney($supplier->opening_balance) !!}
                    </small>
                </div>
            </div>
        </div>
    </div>

    <!-- Purchases History Table -->
    <div class="card shadow-sm border mb-4" style="background: #ffffff;">
        <div class="card-header p-3 bg-light border-bottom d-flex justify-content-between align-items-center">
            <h5 class="mb-0 font-weight-bold text-dark"><i class="fa fa-shopping-bag text-primary mr-2"></i> Purchases from this Supplier</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-bordered mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th class="text-dark font-weight-bold" style="width: 110px;">Date</th>
                            <th class="text-dark font-weight-bold" style="width: 140px;">Invoice #</th>
                            <th class="text-dark font-weight-bold">Products Purchased</th>
                            <th class="text-right text-dark font-weight-bold" style="width: 130px;">Total Bill</th>
                            <th class="text-right text-dark font-weight-bold" style="width: 130px;">Paid</th>
                            <th class="text-right text-dark font-weight-bold" style="width: 130px;">Due</th>
                            <th class="text-center text-dark font-weight-bold" style="width: 100px;">Status</th>
                            <th class="text-center text-dark font-weight-bold" style="width: 80px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($supplier->purchases as $purchase)
                            <tr>
                                <td class="font-roboto font-weight-bold">{{ $purchase->purchase_date->format('M d, Y') }}</td>
                                <td class="font-roboto small text-primary">{{ $purchase->invoice_number ?: ('PO-#'.$purchase->id) }}</td>
                                <td>
                                    <div class="d-flex align-items-center justify-content-between flex-wrap" style="gap: 6px;">
                                        <span class="text-dark font-weight-bold">
                                            <i class="fa fa-cubes text-muted mr-1"></i> {{ $purchase->products->count() }} {{ \Illuminate\Support\Str::plural('Item', $purchase->products->count()) }}
                                            <small class="text-muted">({{ $purchase->products->sum('pivot.quantity') }} pcs)</small>
                                        </span>
                                        <a href="{{ route('admin.purchases.show', $purchase) }}" class="btn btn-outline-primary btn-xs font-weight-bold" title="View Purchase Details">
                                            <i class="fa fa-list mr-1"></i> Details
                                        </a>
                                    </div>
                                </td>
                                <td class="text-right font-roboto font-weight-bold">{!! theMoney($purchase->total_amount) !!}</td>
                                <td class="text-right font-roboto text-success">{!! theMoney($purchase->paid_amount) !!}</td>
                                <td class="text-right font-roboto font-weight-bold {{ $purchase->due_amount > 0 ? 'text-danger' : 'text-dark' }}">
                                    {!! theMoney($purchase->due_amount) !!}
                                </td>
                                <td class="text-center">
                                    @if($purchase->payment_status === 'paid')
                                        <span class="badge badge-success">Paid</span>
                                    @elseif($purchase->payment_status === 'partial')
                                        <span class="badge badge-warning">Partial</span>
                                    @else
                                        <span class="badge badge-danger">Unpaid</span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    <a href="{{ route('admin.purchases.show', $purchase) }}" class="btn btn-outline-info btn-xs" title="View Purchase">
                                        <i class="fa fa-eye"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">No purchases recorded for this supplier yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Purchase Returns Table -->
    <div class="card shadow-sm border mb-4" style="background: #ffffff;">
        <div class="card-header p-3 bg-light border-bottom d-flex justify-content-between align-items-center">
            <h5 class="mb-0 font-weight-bold text-dark"><i class="fa fa-reply-all text-warning mr-2"></i> Purchase Returns to this Supplier</h5>
            <a href="{{ route('admin.purchase-returns.create', ['supplier_id' => $supplier->id]) }}" class="btn btn-outline-warning btn-xs font-weight-bold text-dark">
                <i class="fa fa-plus mr-1"></i> Add Return
            </a>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-bordered mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th class="text-dark font-weight-bold" style="width: 110px;">Return Date</th>
                            <th class="text-dark font-weight-bold" style="width: 150px;">Return #</th>
                            <th class="text-dark font-weight-bold">Products Returned</th>
                            <th class="text-right text-dark font-weight-bold" style="width: 130px;">Total Returned</th>
                            <th class="text-right text-dark font-weight-bold" style="width: 130px;">Cash Refund</th>
                            <th class="text-right text-dark font-weight-bold" style="width: 130px;">Due Adjusted</th>
                            <th class="text-center text-dark font-weight-bold" style="width: 110px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($supplier->purchaseReturns as $ret)
                            <tr>
                                <td class="font-roboto font-weight-bold">{{ $ret->return_date->format('M d, Y') }}</td>
                                <td class="font-roboto font-weight-bold">
                                    <a href="{{ route('admin.purchase-returns.show', $ret) }}" class="text-primary">
                                        {{ $ret->return_number ?: ('PR-#'.$ret->id) }}
                                    </a>
                                    @if($ret->purchase)
                                        <div class="small text-muted">PO: {{ $ret->purchase->invoice_number ?: ('#'.$ret->purchase->id) }}</div>
                                    @endif
                                </td>
                                <td>
                                    <span class="text-dark font-weight-bold">
                                        <i class="fa fa-cubes text-muted mr-1"></i> {{ $ret->items->count() }} {{ \Illuminate\Support\Str::plural('Item', $ret->items->count()) }}
                                        <small class="text-muted">({{ $ret->items->sum('quantity') }} pcs)</small>
                                    </span>
                                    @if($ret->notes)
                                        <div class="small text-muted">{{ $ret->notes }}</div>
                                    @endif
                                </td>
                                <td class="text-right font-roboto font-weight-bold">{!! theMoney($ret->total_amount) !!}</td>
                                <td class="text-right font-roboto text-success">{!! $ret->refund_amount > 0 ? theMoney($ret->refund_amount) : '—' !!}</td>
                                <td class="text-right font-roboto font-weight-bold text-primary">{!! $ret->due_adjusted > 0 ? theMoney($ret->due_adjusted) : '—' !!}</td>
                                <td class="text-center">
                                    <a href="{{ route('admin.purchase-returns.show', $ret) }}" class="btn btn-outline-info btn-xs" title="View Return">
                                        <i class="fa fa-eye"></i>
                                    </a>
                                    <a href="{{ route('admin.purchase-returns.edit', $ret) }}" class="btn btn-outline-warning btn-xs" title="Edit Return">
                                        <i class="fa fa-edit"></i>
                                    </a>
                                    <form action="{{ route('admin.purchase-returns.destroy', $ret) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete this purchase return? Stock, supplier due, and accounting ledger will be reverted.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-xs" title="Delete Return">
                                            <i class="fa fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">No purchase returns recorded for this supplier yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Payments Made Table -->
    <div class="card shadow-sm border mb-4" style="background: #ffffff;">
        <div class="card-header p-3 bg-light border-bottom d-flex justify-content-between align-items-center">
            <h5 class="mb-0 font-weight-bold text-dark"><i class="fa fa-credit-card text-success mr-2"></i> Payment Records & Disbursements</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-bordered mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th class="text-dark font-weight-bold" style="width: 110px;">Payment Date</th>
                            <th class="text-dark font-weight-bold">Paid From Account</th>
                            <th class="text-dark font-weight-bold">Reference / Cheque</th>
                            <th class="text-dark font-weight-bold">Notes</th>
                            <th class="text-right text-dark font-weight-bold" style="width: 150px;">Amount Paid</th>
                            <th class="text-center text-dark font-weight-bold" style="width: 80px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($supplier->purchasePayments as $payment)
                            <tr>
                                <td class="font-roboto font-weight-bold">{{ $payment->payment_date->format('M d, Y') }}</td>
                                <td>
                                    <span class="badge badge-light-primary text-primary font-weight-bold">
                                        {{ $payment->account->name ?? 'Cash/Bank' }}
                                    </span>
                                    @if($payment->purchase_id)
                                        <div class="small mt-1 text-muted">
                                            <i class="fa fa-shopping-bag mr-1"></i>Purchase #{{ $payment->purchase?->invoice_number ?: $payment->purchase_id }}
                                        </div>
                                    @endif
                                </td>
                                <td>{{ $payment->reference ?? '—' }}</td>
                                <td>{{ $payment->notes ?? '—' }}</td>
                                <td class="text-right font-roboto font-weight-bold text-success">
                                    {!! theMoney($payment->amount) !!}
                                </td>
                                <td class="text-center">
                                    <form action="{{ route('admin.suppliers.payments.destroy', [$supplier, $payment]) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete this payment of TK {{ number_format((float) $payment->amount, 2) }}? The supplier outstanding due will be updated and any linked accounting transaction will be removed.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-xs" title="Delete Payment">
                                            <i class="fa fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No payments recorded for this supplier yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal: Disburse Payment -->
<div class="modal fade" id="paySupplierModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form action="{{ route('admin.suppliers.payment', $supplier) }}" method="POST">
                @csrf
                <div class="modal-header bg-light p-3">
                    <h5 class="modal-title font-weight-bold">Disburse Payment to {{ $supplier->name }}</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body p-4">
                    <div class="alert alert-info py-2 mb-3">
                        Current Outstanding Due: <strong>{!! theMoney($supplier->current_due) !!}</strong>
                    </div>

                    <div class="form-group">
                        <label for="amount_pay">Payment Amount (BDT) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" name="amount" id="amount_pay" class="form-control h5 font-weight-bold" max="{{ $supplier->current_due > 0 ? $supplier->current_due : 1000000 }}" value="{{ $supplier->current_due > 0 ? $supplier->current_due : '' }}" required>
                    </div>

                    <div class="form-group">
                        <label for="account_id_pay">Paid From Account <span class="text-danger">*</span></label>
                        <select name="account_id" id="account_id_pay" class="form-control" required>
                            @foreach($accounts as $acc)
                                <option value="{{ $acc->id }}">{{ $acc->name }} (Balance: {{ number_format($acc->current_balance, 2) }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="payment_date_pay">Payment Date <span class="text-danger">*</span></label>
                        <input type="date" name="payment_date" id="payment_date_pay" class="form-control" value="{{ now()->toDateString() }}" required>
                    </div>

                    <div class="form-group">
                        <label for="purchase_id_pay">Specific Purchase (Optional)</label>
                        <select name="purchase_id" id="purchase_id_pay" class="form-control">
                            <option value="">-- General Supplier Due Payment --</option>
                            @foreach($supplier->purchases->where('due_amount', '>', 0) as $p)
                                <option value="{{ $p->id }}">{{ $p->invoice_number ?: ('Purchase #'.$p->id) }} - Due: {{ number_format($p->due_amount, 2) }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="reference_pay">Reference / Cheque / Trx ID</label>
                        <input type="text" name="reference" id="reference_pay" class="form-control" placeholder="Optional reference">
                    </div>

                    <div class="form-group">
                        <label for="notes_pay">Notes</label>
                        <input type="text" name="notes" id="notes_pay" class="form-control" placeholder="Optional notes">
                    </div>
                </div>
                <div class="modal-footer p-3 bg-light">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success px-4"><i class="fa fa-check mr-1"></i> Confirm Payment</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('css')
<style>
    .border-left-primary { border-left: 4px solid #6366f1 !important; }
    .border-left-info    { border-left: 4px solid #06b6d4 !important; }
    .border-left-warning { border-left: 4px solid #f59e0b !important; }
    .border-left-danger  { border-left: 4px solid #ef4444 !important; }
    .badge-light-primary { background-color: rgba(99, 102, 241, 0.12); }

    @media print {
        .main-nav, .page-main-header, .footer, .breadcrumb, .breadcrumb-right, .modal, .btn {
            display: none !important;
        }
        .card {
            border: 1px solid #ddd !important;
            box-shadow: none !important;
            margin-bottom: 15px !important;
            page-break-inside: avoid !important;
        }
    }
</style>
@endpush

@extends('layouts.light.master')

@section('title', 'Edit Purchase Return ' . ($purchaseReturn->return_number ?: ('#'.$purchaseReturn->id)))

@section('breadcrumb-title')
    <h3>Edit Purchase Return</h3>
@endsection

@section('breadcrumb-items')
    <li class="breadcrumb-item"><a href="{{ route('admin.purchases.index') }}">Purchases</a></li>
    <li class="breadcrumb-item"><a href="{{ route('admin.purchase-returns.index') }}">Purchase Returns</a></li>
    <li class="breadcrumb-item active">{{ $purchaseReturn->return_number ?: ('#'.$purchaseReturn->id) }}</li>
@endsection

@section('breadcrumb-right')
    <div class="d-flex align-items-center" style="gap: 8px;">
        <a href="{{ route('admin.purchase-returns.show', $purchaseReturn) }}" class="btn btn-outline-info btn-sm">
            <i class="fa fa-eye mr-1"></i> View Voucher
        </a>
        <a href="{{ route('admin.purchase-returns.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="fa fa-list mr-1"></i> Return History
        </a>
    </div>
@endsection

@section('content')
<div class="container-fluid pb-5 mb-5" style="padding-bottom: 80px;">
    <div class="row">
        <div class="col-12">
            @livewire('admin.purchase-return-edit', ['purchaseReturn' => $purchaseReturn])
        </div>
    </div>
</div>
@endsection

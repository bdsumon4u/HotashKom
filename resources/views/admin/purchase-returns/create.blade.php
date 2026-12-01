@extends('layouts.light.master')

@section('title', 'New Purchase Return')

@section('breadcrumb-title')
    <h3>New Purchase Return</h3>
@endsection

@section('breadcrumb-items')
    <li class="breadcrumb-item"><a href="{{ route('admin.purchases.index') }}">Purchases</a></li>
    <li class="breadcrumb-item"><a href="{{ route('admin.purchase-returns.index') }}">Purchase Returns</a></li>
    <li class="breadcrumb-item active">Create Return</li>
@endsection

@section('breadcrumb-right')
    <a href="{{ route('admin.purchase-returns.index') }}" class="btn btn-outline-secondary btn-sm">
        <i class="fa fa-list mr-1"></i> Return History
    </a>
@endsection

@section('content')
<div class="container-fluid pb-5 mb-5" style="padding-bottom: 80px;">
    <div class="row">
        <div class="col-12">
            @livewire('admin.purchase-return-create', ['supplierId' => $supplierId, 'purchaseId' => $purchaseId])
        </div>
    </div>
</div>
@endsection

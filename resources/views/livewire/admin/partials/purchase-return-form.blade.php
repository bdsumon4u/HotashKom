<div>
    @if (session()->has('success'))
        <div class="alert alert-success shadow-sm mb-4">
            <i class="fa fa-check-circle mr-1"></i> {{ session('success') }}
        </div>
    @endif

    <div class="alert alert-warning border-left-warning shadow-sm mb-4" style="border-left: 4px solid #f59e0b; background: #fffbeb; color: #78350f;">
        <div class="d-flex align-items-center">
            <i class="fa fa-reply-all fa-2x mr-3 text-warning"></i>
            <div>
                <strong class="d-block font-weight-bold">Purchase Return to Supplier (সাপ্লায়ারকে পণ্য ফেরত)</strong>
                <span class="small">
                    Submitting this form will automatically <strong>deduct warehouse product stock &amp; adjust stock value</strong>, <strong>reduce Supplier Outstanding Due</strong> (and/or record cash refund), and post double-entry journals to <strong>Inventory (#1004)</strong> &amp; <strong>Accounts Payable (#2001)</strong>.
                </span>
            </div>
        </div>
    </div>

    <form wire:submit.prevent="save">
        <!-- Supplier & Return Meta Card -->
        <div class="card shadow-sm border mb-4 bg-white">
            <div class="card-header bg-light border-bottom p-3">
                <h6 class="mb-0 font-weight-bold text-dark">
                    <i class="fa fa-truck text-warning mr-2"></i> Supplier &amp; Return Details
                </h6>
            </div>
            <div class="card-body p-3">
                <div class="form-row">
                    <div class="form-group col-md-4">
                        <label for="supplier_id" class="font-weight-bold text-dark">Supplier <span class="text-danger">*</span></label>
                        <select class="form-control font-weight-bold text-dark" id="supplier_id" wire:model.live="supplier_id" required>
                            <option value="">-- Select Supplier --</option>
                            @foreach($suppliers as $sup)
                                <option value="{{ $sup->id }}">
                                    {{ $sup->name }}@if($sup->company_name) ({{ $sup->company_name }})@endif — Due: ৳{{ number_format((float) $sup->current_due, 2) }}
                                </option>
                            @endforeach
                        </select>
                        @error('supplier_id') <span class="text-danger small">{{ $message }}</span> @enderror
                    </div>

                    <div class="form-group col-md-4">
                        <label for="purchase_id" class="font-weight-bold text-dark">Linked Purchase Invoice (Optional)</label>
                        <div class="input-group">
                            <select class="form-control text-dark" id="purchase_id" wire:model.live="purchase_id" @if(!$supplier_id) disabled @endif>
                                <option value="">-- General Return (No specific PO) --</option>
                                @foreach($supplierPurchases as $po)
                                    <option value="{{ $po->id }}">
                                        {{ $po->invoice_number ?: ('PO-#'.$po->id) }} ({{ $po->purchase_date->format('d M Y') }} — ৳{{ number_format((float) $po->total_amount, 2) }})
                                    </option>
                                @endforeach
                            </select>
                            @if($purchase_id)
                                <div class="input-group-append">
                                    <button type="button" class="btn btn-outline-primary btn-sm font-weight-bold" wire:click="loadPurchaseItems" title="Load products from this purchase">
                                        <i class="fa fa-download mr-1"></i> Load Items
                                    </button>
                                </div>
                            @endif
                        </div>
                        @error('purchase_id') <span class="text-danger small">{{ $message }}</span> @enderror
                    </div>

                    <div class="form-group col-md-2">
                        <label for="return_date" class="font-weight-bold text-dark">Return Date <span class="text-danger">*</span></label>
                        <input type="date" class="form-control font-weight-bold text-dark" id="return_date" wire:model.defer="return_date" required>
                        @error('return_date') <span class="text-danger small">{{ $message }}</span> @enderror
                    </div>

                    <div class="form-group col-md-2">
                        <label for="return_number" class="font-weight-bold text-dark">Return #</label>
                        <input type="text" class="form-control text-dark" id="return_number" wire:model.defer="return_number" placeholder="Auto (PR-...)">
                        @error('return_number') <span class="text-danger small">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-4 mb-0">
                        <label for="reference" class="font-weight-bold text-dark">Reference / Challan #</label>
                        <input type="text" class="form-control text-dark" id="reference" wire:model.defer="reference" placeholder="Optional return challan / invoice ref">
                        @error('reference') <span class="text-danger small">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group col-md-8 mb-0">
                        <label for="notes" class="font-weight-bold text-dark">Notes / Return Reason</label>
                        <input type="text" class="form-control text-dark" id="notes" wire:model.defer="notes" placeholder="e.g. Defective batch returned to supplier / wrong items delivered">
                        @error('notes') <span class="text-danger small">{{ $message }}</span> @enderror
                    </div>
                </div>
            </div>
        </div>

        <!-- Product Search & Returned Items Table -->
        <div class="card shadow-sm border mb-4 bg-white">
            <div class="card-header bg-light border-bottom p-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 font-weight-bold text-dark">
                    <i class="fa fa-cubes text-primary mr-2"></i> Select Products &amp; Return Purchase Prices
                </h6>
                <span class="badge badge-light border text-dark">{{ count($items) }} {{ \Illuminate\Support\Str::plural('product', count($items)) }} selected</span>
            </div>
            <div class="card-body p-3">
                <div class="form-group position-relative mb-3">
                    <label for="product-search-purchase-return" class="font-weight-bold text-dark">Search Product or Variant <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <div class="input-group-prepend">
                            <span class="input-group-text bg-white"><i class="fa fa-search text-muted"></i></span>
                        </div>
                        <input type="text" class="form-control" id="product-search-purchase-return" placeholder="Type product name or SKU to add items to return..." wire:model.live.debounce.350ms="search" :key="$inputKey" autocomplete="off">
                    </div>

                    @if(strlen($search) > 2 && count($products) > 0)
                        <div class="bg-white border rounded shadow-lg position-absolute w-100 mt-1" style="z-index: 1050; max-height: 320px; overflow-y: auto;">
                            @foreach($products as $product)
                                <div class="dropdown-item py-2 border-bottom cursor-pointer d-flex justify-content-between align-items-center" wire:click="selectProduct({{ $product->id }})" style="cursor: pointer;">
                                    <div>
                                        <strong class="text-dark">{{ $product->name }}</strong>
                                        <span class="text-muted ml-1">({{ $product->sku }})</span>
                                        @if($product->brand)
                                            <span class="badge badge-light border ml-1">{{ $product->brand->name }}</span>
                                        @endif
                                        <div class="small text-muted">
                                            Stock: <span class="font-weight-bold text-dark">{{ $product->stock_count }}</span> |
                                            Avg Cost: <span class="font-weight-bold text-success">৳{{ number_format((float) ($product->average_purchase_price ?? 0), 2) }}</span>
                                        </div>
                                    </div>
                                    <button type="button" class="btn btn-outline-primary btn-sm"><i class="fa fa-plus"></i> Add</button>
                                </div>
                                @if(isset($product->variations) && count($product->variations) > 0)
                                    <div class="bg-light pl-4 pr-2 py-1">
                                        @foreach($product->variations as $variation)
                                            <div class="dropdown-item py-1 small rounded border-bottom cursor-pointer d-flex justify-content-between align-items-center" wire:click.stop="selectVariant({{ $variation->id }})" style="cursor: pointer;">
                                                <div>
                                                    <span class="font-weight-bold text-secondary">{{ $product->name }} [{{ $variation->name }}]</span>
                                                    <span class="text-muted">({{ $variation->sku }})</span>
                                                    @foreach($variation->options as $option)
                                                        <span class="badge badge-info">{{ $option->name }}</span>
                                                    @endforeach
                                                    <div class="text-muted" style="font-size: 11px;">
                                                        Stock: {{ $variation->stock_count }} | Avg Cost: ৳{{ number_format((float) ($variation->average_purchase_price ?? $product->average_purchase_price ?? 0), 2) }}
                                                    </div>
                                                </div>
                                                <button type="button" class="btn btn-outline-primary btn-xs py-0 px-2"><i class="fa fa-plus"></i></button>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    @endif
                </div>

                @error('items') <div class="alert alert-danger py-2 px-3 small">{{ $message }}</div> @enderror

                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th>Product / Variant</th>
                                <th class="text-center" style="width: 130px;">Current Stock</th>
                                <th style="width: 180px;">Return Price (৳) <span class="text-danger">*</span></th>
                                <th style="width: 140px;" class="text-center">Return Qty <span class="text-danger">*</span></th>
                                <th class="text-right" style="width: 160px;">Subtotal (৳)</th>
                                <th class="text-center" style="width: 60px;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($items as $index => $item)
                                @php
                                    $qty = (int) ($item['quantity'] ?? 0);
                                    $price = (float) ($item['price'] ?? 0);
                                    $stockCount = (int) ($item['stock_count'] ?? 0);
                                @endphp
                                <tr wire:key="pr-item-{{ $item['product_id'] }}">
                                    <td>
                                        <div class="font-weight-bold text-dark">{{ $item['name'] }}</div>
                                        <div class="small text-muted">
                                            SKU: <span class="badge badge-light border">{{ $item['sku'] ?: '—' }}</span>
                                            @if(!empty($item['avg_cost']))
                                                <span class="ml-1">Avg Cost: <strong>৳{{ number_format((float) $item['avg_cost'], 2) }}</strong></span>
                                            @endif
                                            @foreach($item['options'] ?? [] as $opt)
                                                <span class="badge badge-info">{{ $opt }}</span>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge {{ $stockCount > 0 ? 'badge-secondary' : 'badge-danger' }} px-2 py-1">{{ $stockCount }} in stock</span>
                                        @if(!$isEdit && $qty > $stockCount)
                                            <div class="text-danger small font-weight-bold mt-1">Exceeds current stock</div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="input-group">
                                            <div class="input-group-prepend">
                                                <span class="input-group-text py-0 px-2">৳</span>
                                            </div>
                                            <input type="number" step="0.01" min="0.01" class="form-control font-weight-bold text-dark" wire:model.live.debounce.300ms="items.{{ $index }}.price" placeholder="Price" required>
                                        </div>
                                        @error('items.'.$index.'.price') <span class="text-danger small d-block">{{ $message }}</span> @enderror
                                    </td>
                                    <td>
                                        <input type="number" min="1" step="1" class="form-control text-center font-weight-bold" wire:model.live.debounce.300ms="items.{{ $index }}.quantity" required>
                                        @error('items.'.$index.'.quantity') <span class="text-danger small d-block">{{ $message }}</span> @enderror
                                    </td>
                                    <td class="text-right font-roboto font-weight-bold text-dark" style="font-size: 15px;">
                                        ৳{{ number_format($price * $qty, 2) }}
                                    </td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-outline-danger btn-sm" wire:click="removeItem({{ $index }})" title="Remove item">
                                            <i class="fa fa-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center py-5 text-muted">
                                        <i class="fa fa-reply-all fa-3x mb-3 text-secondary d-block"></i>
                                        <strong>No products added for return yet.</strong>
                                        <p class="small mb-0">Search products above or select a supplier purchase invoice and click Load Items.</p>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if(count($items) > 0)
                            <tfoot class="bg-light">
                                <tr>
                                    <th colspan="3" class="text-right font-weight-bold">Total Return Summary:</th>
                                    <th class="text-center h6 font-weight-bold text-danger mb-0">-{{ number_format($totalQuantity) }} pcs</th>
                                    <th class="text-right h5 font-weight-bold text-primary mb-0">৳{{ number_format($totalAmount, 2) }}</th>
                                    <th></th>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </div>
        </div>

        <!-- Settlement & Accounting Summary Card -->
        <div class="row">
            <div class="col-md-6 mb-4">
                <div class="card shadow-sm border h-100 bg-white">
                    <div class="card-header bg-light border-bottom p-3">
                        <h6 class="mb-0 font-weight-bold text-dark">
                            <i class="fa fa-balance-scale text-success mr-2"></i> Refund &amp; Supplier Due Adjustment
                        </h6>
                    </div>
                    <div class="card-body p-3">
                        <div class="form-group">
                            <label for="refund_amount" class="font-weight-bold text-dark">Cash / Bank Refund Received from Supplier (৳)</label>
                            <div class="input-group">
                                <div class="input-group-prepend">
                                    <span class="input-group-text py-0 px-2">৳</span>
                                </div>
                                <input type="number" step="0.01" min="0" max="{{ $totalAmount }}" class="form-control font-weight-bold text-dark" id="refund_amount" wire:model.live.debounce.300ms="refund_amount" placeholder="0.00">
                                <div class="input-group-append">
                                    <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="fullDueAdjustment" title="Adjust full amount against supplier due">Adjust Due</button>
                                    <button type="button" class="btn btn-outline-success btn-sm" wire:click="fullRefund" title="Full cash refund received">Full Cash</button>
                                </div>
                            </div>
                            <small class="text-muted">Leave 0 if supplier adjusts the full return value against your outstanding due.</small>
                            @error('refund_amount') <span class="text-danger small d-block">{{ $message }}</span> @enderror
                        </div>

                        @if($refundAmountValue > 0 && config('accounting.enabled', false))
                            <div class="form-group">
                                <label for="refund_account_id" class="font-weight-bold text-dark">Refund Received Into Account <span class="text-danger">*</span></label>
                                <select class="form-control font-weight-bold text-dark" id="refund_account_id" wire:model.defer="refund_account_id">
                                    <option value="">-- Select Asset Account --</option>
                                    @foreach($accounts as $acc)
                                        <option value="{{ $acc->id }}">{{ $acc->name }} (Balance: ৳{{ number_format((float) $acc->current_balance, 2) }})</option>
                                    @endforeach
                                </select>
                                @error('refund_account_id') <span class="text-danger small d-block">{{ $message }}</span> @enderror
                            </div>
                        @endif

                        <div class="p-3 bg-light border rounded mt-2">
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-dark">Total Return Value:</span>
                                <strong class="font-roboto text-dark">৳{{ number_format($totalAmount, 2) }}</strong>
                            </div>
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-dark">Cash / Bank Refund Received:</span>
                                <strong class="font-roboto text-success">৳{{ number_format($refundAmountValue, 2) }}</strong>
                            </div>
                            <div class="d-flex justify-content-between pt-2 border-top">
                                <span class="font-weight-bold text-dark">Deducted from Supplier Due:</span>
                                <strong class="font-roboto text-primary" style="font-size: 16px;">৳{{ number_format($dueAdjusted, 2) }}</strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-6 mb-4">
                <div class="card shadow-sm border h-100 bg-white">
                    <div class="card-header bg-light border-bottom p-3">
                        <h6 class="mb-0 font-weight-bold text-dark">
                            <i class="fa fa-calculator text-primary mr-2"></i> Impact Preview (Stock, Supplier &amp; Ledger)
                        </h6>
                    </div>
                    <div class="card-body p-3">
                        @if($selectedSupplier)
                            @php
                                $currentDue = (float) $selectedSupplier->current_due;
                                $projectedDue = $isEdit
                                    ? $currentDue + (float) ($purchaseReturn->due_adjusted ?? 0) - $dueAdjusted
                                    : $currentDue - $dueAdjusted;
                            @endphp
                            <div class="p-2 mb-3 bg-light rounded border">
                                <div class="small text-muted font-weight-bold text-uppercase mb-1">Supplier Balance ({{ $selectedSupplier->name }})</div>
                                <div class="d-flex justify-content-between small mb-1">
                                    <span>Current Outstanding Due:</span>
                                    <strong class="font-roboto">৳{{ number_format($currentDue, 2) }}</strong>
                                </div>
                                <div class="d-flex justify-content-between">
                                    <span class="font-weight-bold text-dark">Projected Due After Return:</span>
                                    <strong class="font-roboto {{ $projectedDue > 0 ? 'text-danger' : 'text-success' }}">
                                        ৳{{ number_format($projectedDue, 2) }}
                                        @if($projectedDue < 0)
                                            <small>(Supplier Credit/Advance)</small>
                                        @endif
                                    </strong>
                                </div>
                            </div>
                        @else
                            <div class="alert alert-light border small text-muted mb-3">
                                Select a supplier above to preview supplier balance impact.
                            </div>
                        @endif

                        <div class="p-2 bg-light rounded border">
                            <div class="small text-muted font-weight-bold text-uppercase mb-1">Double-Entry Journal Preview</div>
                            <ul class="list-unstyled small mb-0">
                                @if($refundAmountValue > 0)
                                    <li class="d-flex justify-content-between py-1 border-bottom">
                                        <span><strong>Dr.</strong> Cash / Bank Refund Account</span>
                                        <span class="font-roboto font-weight-bold text-success">+৳{{ number_format($refundAmountValue, 2) }}</span>
                                    </li>
                                @endif
                                @if($dueAdjusted > 0)
                                    <li class="d-flex justify-content-between py-1 border-bottom">
                                        <span><strong>Dr.</strong> Accounts Payable (#2001)</span>
                                        <span class="font-roboto font-weight-bold text-primary">৳{{ number_format($dueAdjusted, 2) }}</span>
                                    </li>
                                @endif
                                <li class="d-flex justify-content-between py-1">
                                    <span><strong>Cr.</strong> Inventory / Product Stock (#1004)</span>
                                    <span class="font-roboto font-weight-bold text-danger">-৳{{ number_format($totalAmount, 2) }}</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Action Footer -->
        <div class="card shadow-sm border mb-4 bg-white">
            <div class="card-body p-3 d-flex justify-content-between align-items-center flex-wrap" style="gap: 10px;">
                <div class="text-dark">
                    <strong>{{ count($items) }}</strong> {{ \Illuminate\Support\Str::plural('product', count($items)) }}
                    (<strong>-{{ number_format($totalQuantity) }} pcs</strong>) |
                    Total Return: <strong class="text-primary">৳{{ number_format($totalAmount, 2) }}</strong>
                </div>
                <div>
                    <a href="{{ route('admin.purchase-returns.index') }}" class="btn btn-secondary mr-2">Cancel</a>
                    <button type="submit" class="btn btn-primary px-4 font-weight-bold" @if(count($items) === 0) disabled @endif>
                        <i class="fa fa-save mr-1"></i> {{ $isEdit ? 'Update Purchase Return' : 'Confirm Purchase Return' }}
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

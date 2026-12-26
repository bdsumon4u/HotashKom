@push('styles')
<style>
    #courier-report img {
        width: 50px;
    }
</style>
@endpush
<div class="row">
    <div class="col-12 col-lg-6 col-xl-7">
        <div class="shadow-sm card rounded-0">
            <div class="p-3 card-header">
                <h5 class="card-title">Billing details</h5>
            </div>
            <div class="p-3 card-body">
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <x-label for="name">Name</x-label> <span class="text-danger">*</span>
                        <x-input name="name" wire:model="name" placeholder="Type your name here" :disabled="isReseller() && !is_null($order->source_id)" />
                        <x-error field="name" />
                    </div>
                    <div class="form-group col-md-6">
                        <x-label for="phone">Phone</x-label> <span class="text-danger">*</span>
                        <x-input type="tel" name="phone" wire:model="phone"
                            placeholder="Type your phone number here" :disabled="isReseller() && !is_null($order->source_id)" />
                        <x-error field="phone" />
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-12">
                        <x-label for="email">Email Address</x-label>
                        <x-input type="email" name="email" wire:model="email" placeholder="Email Address" :disabled="isReseller() && !is_null($order->source_id)" />
                        <x-error field="email" />
                    </div>
                </div>
                <div class="form-group">
                    <label class="d-block">Delivery Charge City <span class="text-danger">*</span></label>
                    <div class="form-control h-auto @error('shipping_area') is-invalid @enderror">
                        @foreach (app(\App\Services\DeliveryAreaService::class)->getDeliveryAreas() as $index => $area)
                            <div class="custom-control custom-radio custom-control-inline">
                                <input type="radio" class="custom-control-input" id="shipping-area-{{ $index }}" name="shipping"
                                    wire:model.live="shipping_area" value="{{ data_get($area, 'name') }}" @disabled(isReseller() && !is_null($order->source_id))>
                                <label class="custom-control-label" for="shipping-area-{{ $index }}">{{ data_get($area, 'name') }}</label>
                            </div>
                        @endforeach
                    </div>
                    <x-error field="shipping_area" />
                </div>
                <div class="form-group">
                    <x-label for="address">Address</x-label> <span class="text-danger">*</span>
                    <x-input name="address" wire:model="address" placeholder="Enter Correct Address" :disabled="isReseller() && !is_null($order->source_id)" />
                    <x-error field="address" />
                </div>
                <div class="form-group">
                    <label class="d-block">Courier <span class="text-danger">*</span></label>
                    <div class="border p-2 @error('courier') is-invalid @enderror">
                        @foreach (couriers() as $provider)
                            <div class="custom-control custom-radio custom-control-inline" wire:key="courier-option-{{ $provider }}">
                                <input type="radio" class="custom-control-input" id="{{ $provider }}" name="courier"
                                    wire:model.live="courier" value="{{ $provider }}" @disabled(isReseller() && !is_null($order->source_id))>
                                <label class="custom-control-label"
                                    for="{{ $provider }}">{{ $provider }}</label>
                            </div>
                        @endforeach
                    </div>
                    <x-error field="courier" />
                </div>
                @if (config('pathao.legacy', true))
                @php
                    $showPathaoFields = $courier === 'Pathao' || (config('paperfly.enabled') && $courier === 'Paperfly');
                @endphp
                <div Pathao class="form-row @if (! $showPathaoFields) d-none @endif">
                    <div class="form-group col-md-4">
                        <label for="">City @if ((setting('Pathao')->enabled ?? false) && $showPathaoFields)<span class="text-danger">*</span>@endif</label>
                        <select class="form-control @error('city_id') is-invalid @enderror" wire:model.live="city_id" @disabled(isReseller() && !is_null($order->source_id))>
                            <option value="" selected>Select City</option>
                            @foreach ($pathaoCities as $city)
                                <option value="{{ $city->city_id }}">
                                    {{ $city->city_name }}
                                </option>
                            @endforeach
                        </select>
                        <x-error field="city_id" />
                    </div>
                    <div class="form-group col-md-4">
                        <label for="">Area @if ((setting('Pathao')->enabled ?? false) && $showPathaoFields)<span class="text-danger">*</span>@endif</label>
                        <div wire:loading.class="d-flex" wire:target="city_id" class="d-none h-100 align-items-center">
                            Loading Area...
                        </div>
                        <select wire:loading.remove wire:target="city_id" class="form-control @error('area_id') is-invalid @enderror" wire:model="area_id" @disabled(isReseller() && !is_null($order->source_id))>
                            <option value="" selected>Select Area</option>
                            @foreach ($pathaoAreas as $area)
                                <option value="{{ $area->zone_id }}">
                                    {{ $area->zone_name }}
                                </option>
                            @endforeach
                        </select>
                        <x-error field="area_id" />
                    </div>
                    <div class="col-md-4">
                        <label for="weight">Weight</label>
                        <input type="number" wire:model="weight" class="form-control" placeholder="Weight in KG" @disabled(isReseller() && !is_null($order->source_id))>
                    </div>
                </div>
                @endif
                <div Redx class="form-row @if ($courier != 'Redx') d-none @endif">
                    <div class="form-group col-md-6">
                        <label for="">Area</label>
                        <select selector class="form-control" wire:model="area_id" @disabled(isReseller() && !is_null($order->source_id))>
                            <option value="" selected>Select Area</option>
                            @foreach ($order->redxAreaList() as $area)
                                <option value="{{ $area->id }}" {{ $area->id == $area_id ? 'selected' : '' }}>
                                    {{ $area->name }}
                                </option>
                            @endforeach
                        </select>
                        <x-error field="area_id" />
                    </div>
                    <div class="col-md-6">
                        <label for="weight">Weight</label>
                        <input type="number" wire:model="weight" class="form-control" placeholder="Weight in grams" @disabled(isReseller() && !is_null($order->source_id))>
                    </div>
                </div>
            </div>
        </div>
        <div class="shadow-sm card rounded-0">
            <div class="p-3 card-header">
                <h5 class="card-title">Ordered Products</h5>
                <x-error field="products" />
            </div>
            <div class="p-3 card-body">
                <div class="px-3 row">
                    <input type="search" wire:model.live.debounce.250ms="search" id="search"
                        placeholder="Search Product" class="col-md-6 form-control" @disabled(isReseller() && !is_null($order->source_id))>

                    @if (session()->has('error'))
                        <strong class="col-md-6 text-danger d-flex align-items-center">{{ session('error') }}</strong>
                    @endif
                </div>
                @if ($products->isNotEmpty())
                <div class="my-2 table-responsive" style="max-height: 420px; overflow-y: auto;" tabindex="0" role="region" aria-label="Product search results">
                    <table class="table table-bordered table-hover">
                        <thead>
                            <tr>
                                <th>Image</th>
                                <th>Name</th>
                                <th>Quantity</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($products as $product)
                                @php
                                    $selectedVar = $product;
                                    if ($product->variations->isNotEmpty()) {
                                        $selectedVar = $product->variations->random();
                                    }

                                    if (isset($options[$product->id])) {
                                        $variation = $product->variations->first(function ($item) use (
                                            $options,
                                            $product,
                                        ) {
                                            return $item->options
                                                ->pluck('id')
                                                ->diff($options[$product->id])
                                                ->isEmpty();
                                        });
                                        if ($variation) {
                                            $selectedVar = $variation;
                                        }
                                    }

                                    $order->dataId = $selectedVar->id;
                                    $order->dataMax = $selectedVar->should_track && ! \App\Models\Product::allowsOverselling() ? max(0, $selectedVar->stock_count) : -1;

                                    $optionGroup = $product->variations
                                        ->pluck('options')
                                        ->flatten()
                                        ->unique('id')
                                        ->groupBy('attribute_id');
                                    $attributes = \App\Models\Attribute::find($optionGroup->keys());
                                @endphp
                                <tr>
                                    <td>
                                        <img src="{{ cdn(optional($selectedVar->base_image)->src) }}"
                                            width="100" height="100" alt="">
                                    </td>
                                    <td>
                                        <a class="mb-2 d-block"
                                            href="{{ route('products.show', $selectedVar->slug) }}">{{ $product->name }}</a>

                                        @foreach ($attributes as $attribute)
                                            <div class="mb-2 form-group product__option">
                                                <label class="product__option-label">{{ $attribute->name }}</label>
                                                <div class="input-radio-label">
                                                    <div class="input-radio-label__list">
                                                        @foreach ($optionGroup[$attribute->id] as $option)
                                                            <label>
                                                                <input type="radio"
                                                                    wire:model.live="options.{{ $product->id }}.{{ $attribute->id }}"
                                                                    value="{{ $option->id }}"
                                                                    class="option-picker">
                                                                <span>{{ $option->name }}</span>
                                                            </label>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            </div>
                                        @endforeach
                                    </td>
                                    <td>
                                        <div class="mb-2 w-100">Availability:
                                            <strong>
                                                @if (!$selectedVar->should_track)
                                                    <span class="text-success">In Stock</span>
                                                @else
                                                    <span
                                                        class="text-{{ $selectedVar->stock_count ? 'success' : 'danger' }}">{{ $selectedVar->stock_count }}
                                                        In Stock</span>
                                                @endif
                                            </strong>
                                        </div>
                                        <div
                                            class="mb-2 {{ $selectedVar->selling_price == $selectedVar->price ? '' : 'has-special' }}">
                                            Price:
                                            @if ($selectedVar->selling_price == $selectedVar->price)
                                                {!! theMoney($selectedVar->price) !!}
                                            @else
                                                <span class="font-weight-bold">{!! theMoney($selectedVar->selling_price) !!}</span>
                                                <del class="text-danger">{!! theMoney($selectedVar->price) !!}</del>
                                            @endif
                                        </div>

                                        @if ($available = $selectedVar->in_stock)
                                            <button type="button" class="btn btn-primary"
                                                wire:click="addProduct({{ $selectedVar->id }})" @disabled(isReseller() && !is_null($order->source_id))>Add to Order</button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @endif

                @php
                    $retail = 0;
                @endphp
                @if (! empty($selectedProducts))
                <h6 class="mt-3">Selected Products</h6>
                <div class="my-2 table-responsive">
                    <table class="table table-bordered table-hover">
                        <thead>
                            <tr>
                                <th>Image</th>
                                <th>Name</th>
                                <th>Quantity</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($selectedProducts as $product)
                                @php
                                    $parentId = $product['parent_id'] ?? $product['id'];
                                    $parentProduct = $selectedProductParents[$parentId] ?? null;
                                    $attributes = null;
                                    $optionGroup = null;

                                    if ($parentProduct && $parentProduct->variations->isNotEmpty()) {
                                        // Get option groups for this parent product
                                        $optionGroup = $parentProduct->variations
                                            ->pluck('options')
                                            ->flatten()
                                            ->unique('id')
                                            ->groupBy('attribute_id');
                                        $attributes = \App\Models\Attribute::find($optionGroup->keys());
                                    }
                                @endphp
                                <tr>
                                    <td>
                                        <img src="{{ cdn($product['image'] ?? null) }}" width="100" height="100"
                                            alt="">
                                    </td>
                                    <td>
                                        <a
                                            href="{{ route('products.show', $product['slug']) }}">{{ $product['name'] }}</a>

                                        @if($parentProduct && $parentProduct->variations->isNotEmpty() && isset($attributes))
                                            @foreach ($attributes as $attribute)
                                                <div class="mt-2 mb-2 form-group product__option">
                                                    <label class="product__option-label">{{ $attribute->name }}</label>
                                                    <div class="input-radio-label">
                                                        <div class="input-radio-label__list">
                                                            @foreach ($optionGroup[$attribute->id] as $option)
                                                                <label>
                                                                    <input type="radio"
                                                                        name="selected_product_{{ $product['id'] }}_attribute_{{ $attribute->id }}"
                                                                        wire:change="updateSelectedProductVariation({{ $product['id'] }}, {{ $attribute->id }}, {{ $option->id }})"
                                                                        value="{{ $option->id }}"
                                                                        class="option-picker"
                                                                        @checked(isset($options[$parentId][$attribute->id]) && $options[$parentId][$attribute->id] == $option->id)
                                                                        @disabled(isReseller() && !is_null($order->source_id))>
                                                                    <span>{{ $option->name }}</span>
                                                                </label>
                                                            @endforeach
                                                        </div>
                                                    </div>
                                                </div>
                                            @endforeach
                                        @endif

                                        @if(isOninda() && config('app.resell'))
                                            <div class="mt-2">
                                                <div class="form-row align-items-center mb-1">
                                                    <div class="col-auto">
                                                        <label class="mb-0 small text-muted font-weight-bold" for="product-price-{{ $product['id'] }}">Buy Price:</label>
                                                    </div>
                                                    <div class="col-auto">
                                                        <input type="number"
                                                            id="product-price-{{ $product['id'] }}"
                                                            wire:key="selected-product-price-{{ $product['id'] }}"
                                                            class="form-control form-control-sm"
                                                            style="width: 100px; height: auto; padding: 2px 8px;"
                                                            wire:model.live.debounce.500ms="selectedProducts.{{ $product['id'] }}.price"
                                                            min="0"
                                                            step="any"
                                                            @focus="$event.target.select()"
                                                            @disabled(isReseller() && !is_null($order->source_id))>
                                                    </div>
                                                    <div class="col-auto">
                                                        <label class="mb-0 small text-muted font-weight-bold" for="product-retail-price-{{ $product['id'] }}">Sell Price:</label>
                                                    </div>
                                                    <div class="col-auto">
                                                        <input type="number"
                                                            id="product-retail-price-{{ $product['id'] }}"
                                                            wire:key="selected-product-retail-price-{{ $product['id'] }}"
                                                            class="form-control form-control-sm"
                                                            style="width: 100px; height: auto; padding: 2px 8px;"
                                                            wire:model.live.debounce.500ms="selectedProducts.{{ $product['id'] }}.retail_price"
                                                            min="0"
                                                            step="any"
                                                            @focus="$event.target.select()"
                                                            @disabled(isReseller() && !is_null($order->source_id))>
                                                    </div>
                                                </div>
                                                @error('selectedProducts.' . $product['id'] . '.price')
                                                    <span class="text-danger small d-block">{{ $message }}</span>
                                                @enderror
                                                @error('selectedProducts.' . $product['id'] . '.retail_price')
                                                    <span class="text-danger small d-block">{{ $message }}</span>
                                                @enderror
                                                <div class="text-nowrap small text-muted mt-1">
                                                    Total Price: {!! theMoney(((float)($product['price'] ?? 0)) * (int)($product['quantity'] ?? 0)) !!} (buy);
                                                    <strong class="text-dark">{!! theMoney($amount = ((float)($product['retail_price'] ?? $product['price'] ?? 0)) * (int)($product['quantity'] ?? 0)) !!}</strong> (sell)
                                                </div>
                                            </div>
                                        @else
                                            <div class="mt-2">
                                                <div class="form-row align-items-center mb-1">
                                                    <div class="col-auto">
                                                        <label class="mb-0 small text-muted font-weight-bold" for="product-price-{{ $product['id'] }}">Price:</label>
                                                    </div>
                                                    <div class="col-auto">
                                                        <input type="number"
                                                            id="product-price-{{ $product['id'] }}"
                                                            wire:key="selected-product-price-{{ $product['id'] }}"
                                                            class="form-control form-control-sm"
                                                            style="width: 110px; height: auto; padding: 2px 8px;"
                                                            wire:model.live.debounce.500ms="selectedProducts.{{ $product['id'] }}.price"
                                                            min="0"
                                                            step="any"
                                                            @focus="$event.target.select()"
                                                            @disabled(isReseller() && !is_null($order->source_id))>
                                                    </div>
                                                </div>
                                                @error('selectedProducts.' . $product['id'] . '.price')
                                                    <span class="text-danger small d-block">{{ $message }}</span>
                                                @enderror
                                                <div class="text-nowrap small text-muted mt-1">
                                                    Total Price: <strong class="text-dark">{!! theMoney($amount = ((float)($product['price'] ?? 0)) * (int)($product['quantity'] ?? 0)) !!}</strong>
                                                </div>
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <div class="input-number product__quantity">
                                                <input type="number" id="quantity-{{ $product['id'] }}"
                                                    class="form-control input-number__input"
                                                    name="quantity[{{ $product['id'] }}]"
                                                    value="{{ old('quantity.' . $product['id'], $product['quantity']) }}"
                                                    min="1" readonly style="border-radius: 2px;" @disabled(isReseller() && !is_null($order->source_id))>
                                                <div class="input-number__add"
                                                    @unless(isReseller() && !is_null($order->source_id))
                                                    wire:click="increaseQuantity({{ $product['id'] }})"
                                                    @endunless
                                                >
                                                </div>
                                                <div class="input-number__sub"
                                                    @unless(isReseller() && !is_null($order->source_id))
                                                    wire:click="decreaseQuantity({{ $product['id'] }})"
                                                    @endunless
                                                >
                                                </div>
                                            </div>
                                            @unless(isReseller() && !is_null($order->source_id))
                                            <button type="button" class="btn btn-sm btn-link text-danger ml-2 p-0"
                                                wire:click="removeProduct({{ $product['id'] }})"
                                                wire:confirm="Are you sure you want to remove this product?"
                                                title="Remove Product">
                                                <i class="fa fa-times"></i>
                                            </button>
                                            @endunless
                                        </div>
                                    </td>
                                </tr>
                            @php
                                $retail += (float) $amount;
                            @endphp
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @endif

                @if ($order->exists && config('services.courier_report.cheap'))
                <h5 class="mt-3">Courier Report</h5>
                <div style="height: 645px; overflow: hidden; position: relative;">
                    @if (\Illuminate\Support\Carbon::parse(config('services.courier_report.expires'))->isPast())
                        <div class="alert alert-danger">Courier Report API Expired</div>
                    @else
                        <iframe src="https://www.bdcommerce.app/tools/delivery-fraud-check/{{ $order->phone }}" width="1200" height="800" scrolling="no" style="position: absolute; top: -110px; left: -580px; overflow: hidden;"></iframe>
                    @endif
                </div>
                @endif
            </div>
        </div>
        <livewire:edit-order.activities :order="$order" wire:key="order-activities-{{ $order->id }}" />
    </div>
    <div class="mt-4 col-12 col-lg-6 col-xl-5 mt-lg-0">
        <div class="shadow-sm card rounded-0">
            <div class="p-3 card-header">
                <h5 class="card-title">Your Order</h5>
            </div>
            <div class="p-3 card-body">
                <table class="table checkout__totals table-borderless">
                    <tbody class="checkout__totals-subtotals">
                        <tr>
                            <th style="vertical-align: middle;">Order Status</th>
                            <td>
                                <select wire:model="status" id="status" class="form-control" @disabled($order->status === 'RETURNED' || isReseller() && !is_null($order->source_id))>
                                    @foreach (config('app.orders', []) as $stat)
                                        @php
                                            $adminOnly = isOninda() && config('app.resell') && config('app.only_admin_can_return_or_deliver') && in_array($stat, ['RETURNED', 'DELIVERED']) && !auth('admin')->user()?->is('admin');
                                        @endphp
                                        @if($order->status === 'DELIVERED')
                                            <option value="{{ $stat }}" {{ $stat === 'RETURNED' || $adminOnly ? '' : 'disabled' }}>{{ $stat }}</option>
                                        @elseif($order->status === 'SHIPPING')
                                            <option value="{{ $stat }}" {{ $adminOnly ? 'disabled' : '' }}>{{ $stat }}</option>
                                        @else
                                            <option value="{{ $stat }}" {{ $stat === 'RETURNED' || $adminOnly ? 'disabled' : '' }}>{{ $stat }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            </td>
                        </tr>
                        @if (isOninda() && config('app.resell'))
                        <tr>
                            <th style="vertical-align: middle;">Subtotal</th>
                            <td class="checkout-subtotal">{!! theMoney($subtotal) !!} (buy)<br>{!! theMoney($retail) !!} (sell)</td>
                        </tr>
                        <tr>
                            <th style="font-size: 12px; white-space: nowrap;">Reseller Discount</th>
                            <td>
                                {!! theMoney($order->data['retail_discount'] ?? 0) !!}
                            </td>
                        </tr>
                        <tr>
                            <th style="font-size: 12px; white-space: nowrap;">Reseller Advanced</th>
                            <td>
                                {!! theMoney($order->data['advanced'] ?? 0) !!}
                            </td>
                        </tr>
                        <tr>
                            <th style="font-size: 12px; white-space: nowrap;">Reseller Delivery Charge</th>
                            <td>
                                {!! theMoney($order->data['retail_delivery_fee'] ?? $order->data['shipping_cost']) !!}
                            </td>
                        </tr>
                        @else
                        <tr>
                            <th>Subtotal</th>
                            @if(isOninda())
                            <td class="checkout-subtotal">{!! theMoney($retail) !!}</td>
                            @else
                            <td class="checkout-subtotal">{!! theMoney($subtotal) !!}</td>
                            @endif
                        </tr>
                        <tr>
                            <th style="vertical-align: middle;">Advanced</th>
                            <td>
                                <input type="text" class="form-control" style="height: auto; padding: 2px 8px;" wire:model.live.debounce.500ms="advanced" @disabled(isReseller() && !is_null($order->source_id))>
                            </td>
                        </tr>
                        @endif
                        <tr>
                            <th style="font-size:12px;white-space:nowrap;vertical-align:middle;">Our Delivery Charge</th>
                            <td class="shipping">
                                @if (!isOninda() || config('app.resell'))
                                    <input class="shipping form-control" style="height: auto; padding: 2px 8px;"
                                        type="text"
                                        wire:key="shipping-cost-input-{{ $shipping_area }}"
                                        wire:model.live.debounce.500ms="shipping_cost"
                                        @disabled(isReseller() && !is_null($order->source_id))>
                                @else
                                    <input class="shipping form-control" style="height: auto; padding: 2px 8px;"
                                        type="text"
                                        wire:key="retail-delivery-input-{{ $shipping_area }}"
                                        wire:model.live.debounce.500ms="retail_delivery_fee"
                                        @disabled(isReseller() && !is_null($order->source_id))>
                                @endif
                            </td>
                        </tr>
                    </tbody>
                    <tfoot class="checkout__totals-footer">
                        <tr>
                            <th style="font-size:14px;white-space:nowrap;vertical-align:middle;">Our Discount</th>
                            <td>
                                <input style="height: auto; padding: 2px 8px;" type="text"
                                    wire:model.live.debounce.500ms="discount" class="form-control" @disabled(isReseller() && !is_null($order->source_id))>
                            </td>
                        </tr>
                        @if(($couponDiscount = (float) ($order->data['coupon_discount'] ?? 0)) > 0)
                        <tr>
                            <th style="font-size:14px;white-space:nowrap;vertical-align:middle;">Coupon Discount</th>
                            <td class="text-success">{!! theMoney($couponDiscount) !!}</td>
                        </tr>
                        @endif
                        @if(isOninda() && config('app.resell'))
                        <tr>
                            <th style="font-size:14px;white-space:nowrap;vertical-align:middle;">Packaging Charge</th>
                            <td>
                                <input style="height: auto; padding: 2px 8px;" type="text"
                                    wire:model.live.debounce.500ms="packaging_charge" class="form-control" placeholder="25">
                            </td>
                        </tr>
                        @endif
                        @if(isOninda() && config('app.resell'))
                        <tr>
                            <th style="vertical-align: middle;">Grand Total</th>
                            <td class="checkout-subtotal">
                                <strong>{!! theMoney((float) $subtotal + (float) $shipping_cost + (float) ($packaging_charge ?? $order->data['packaging_charge'] ?? 25) - (float) $discount - (float) ($couponDiscount ?? 0)) !!}</strong> (buy)<br>
                                <strong>{!! theMoney((float) $retail + (float) ($retail_delivery_fee ?: ($order->data['retail_delivery_fee'] ?? $shipping_cost)) - (float) $advanced - (float) ($retail_discount ?: ($order->data['retail_discount'] ?? 0))) !!}</strong> (sell)
                            </td>
                        </tr>
                        @else
                        <tr>
                            <th style="vertical-align: middle;">Grand Total</th>
                            <td class="checkout-subtotal">
                                @if(isOninda())
                                <strong>{!! theMoney((float) $retail + (float) ($retail_delivery_fee ?: ($order->data['retail_delivery_fee'] ?? 0)) - (float) $advanced - (float) $discount - (float) ($couponDiscount ?? 0)) !!}</strong>
                                @else
                                <strong>{!! theMoney((float) $subtotal + (float) $shipping_cost - (float) $discount - (float) $advanced - (float) ($couponDiscount ?? 0)) !!}</strong>
                                @endif
                            </td>
                        </tr>
                        @endif
                        <tr>
                            <th>Note <small>(Optional)</small></th>
                            <td>
                                <div class="form-group">
                                    <x-textarea name="note" wire:model="note" rows="4" :disabled="isReseller() && !is_null($order->source_id)" />
                                    <x-error field="note" />
                                </div>
                            </td>
                        </tr>
                    </tfoot>
                </table>
                <button type="submit" wire:click="updateOrder"
                    class="btn btn-primary btn-xl btn-block" @disabled(isReseller() && !is_null($order->source_id))>Update</button>
            </div>
        </div>
        @if ($order->exists)
            @if(isOninda())
            <div class="shadow-sm card rounded-0">
                <div class="p-3 card-header">
                    <h5 class="mb-0 card-title">Reseller</h5>
                </div>
                <div class="p-3 card-body">
                    <table class="table table-responsive table-borderless w-100">
                        <tbody>
                            <tr>
                                <th class="py-1">Name</th>
                                <td class="py-1">{{ $order->user->name }}</td>
                            </tr>
                            <tr>
                                <th class="py-1">Shop</th>
                                <td class="py-1">{{ $order->user->shop_name ?? 'Walk-in Customer' }}</td>
                            </tr>
                            <tr>
                                <th class="py-1">Phone</th>
                                <td class="py-1">{{ $order->user->phone_number }}</td>
                            </tr>
                            @if(config('app.resell'))
                            <tr>
                                <th class="py-1">Balance</th>
                                <td class="py-1">{{ $order->user->balance }}</td>
                            </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>
            @endif

            <div class="shadow-sm card rounded-0">
                <div class="p-3 card-header">
                    <h5 class="mb-0 card-title">Admin Notes</h5>
                </div>
                <div class="p-3 card-body">
                    <div class="form-group">
                        <x-textarea name="admin_note" wire:model="adminNote" rows="3" placeholder="Write a note for internal tracking..." />
                        <x-error field="adminNote" />
                    </div>
                    <button type="button" class="btn btn-primary btn-sm" wire:click="addOrderNote">Add Note</button>

                    <div class="mt-3">
                        @forelse ($orderNotes as $orderNote)
                            <div class="mb-1 shadow-sm card rounded-0">
                                <div class="px-3 py-2 card-header">
                                    <div class="d-flex justify-content-between">
                                        <div><i class="mr-1 fa fa-user"></i>{{ $orderNote->admin->name }}</div>
                                        <div><i class="mr-1 fa fa-clock-o"></i>{{ $orderNote->created_at->format('d-M-Y h:i A') }}</div>
                                    </div>
                                </div>
                                <div class="p-3 card-body text-info">
                                    {!! nl2br(e($orderNote->note)) !!}
                                </div>
                            </div>
                        @empty
                            <div class="text-muted">No admin notes yet.</div>
                        @endforelse
                    </div>
                </div>
            </div>

            @if (config('services.courier_report.url') && config('services.courier_report.key'))
                <livewire:edit-order.courier-report :order="$order" wire:key="order-courier-report-{{ $order->id }}" />
            @endif

            @if(config('app.utm'))
            <div class="shadow-sm card rounded-0">
                <div class="p-3 card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 card-title">UTM Tracking</h5>
                    @php
                        $source = $order->utm_source;
                    @endphp
                    @if (! empty($source))
                        @php
                            $badgeClass = match (strtolower($source)) {
                                'facebook', 'fb' => 'badge-primary',
                                'google' => 'badge-danger',
                                'tiktok' => 'badge-dark',
                                'instagram' => 'badge-info',
                                'youtube' => 'badge-danger',
                                default => 'badge-secondary',
                            };
                            $sourceLabel = match (strtolower($source)) {
                                'facebook', 'fb' => 'FB',
                                'google' => 'GOOGLE',
                                'tiktok' => 'TIKTOK',
                                'instagram' => 'INSTAGRAM',
                                'youtube' => 'YOUTUBE',
                                default => strtoupper($source),
                            };
                        @endphp
                        <span class="badge {{ $badgeClass }} text-white text-uppercase">{{ $sourceLabel }}{{ $order->utm_source_is_estimated ? ' (estimated)' : '' }}</span>
                    @else
                        <span class="badge badge-secondary">Direct / None</span>
                    @endif
                </div>
                <div class="p-3 card-body">
                    @php
                        $utm = $order->utm;
                        $utmDiagnostics = $order->tracking['utm_diagnostics'] ?? [];
                    @endphp
                    @if (! empty($utm) || ! empty($source))
                        <table class="table table-sm table-bordered mb-0">
                            <tbody>
                                @if (! empty($order->utm_source))
                                    <tr>
                                        <th width="35%" class="py-1 bg-light">Source</th>
                                        <td class="py-1 font-weight-bold text-primary text-uppercase">{{ $order->utm_source }}{{ $order->utm_source_is_estimated ? ' (estimated)' : '' }}</td>
                                    </tr>
                                @endif
                                @if (! empty($order->utm_medium))
                                    <tr>
                                        <th class="py-1 bg-light">Medium</th>
                                        <td class="py-1">{{ $order->utm_medium }}</td>
                                    </tr>
                                @endif
                                @if (! empty($order->utm_campaign))
                                    <tr>
                                        <th class="py-1 bg-light">Campaign</th>
                                        <td class="py-1 font-weight-bold">{{ $order->utm_campaign }}</td>
                                    </tr>
                                @endif
                                @if (! empty($utm['utm_content']))
                                    <tr>
                                        <th class="py-1 bg-light">Content</th>
                                        <td class="py-1">{{ $utm['utm_content'] }}</td>
                                    </tr>
                                @endif
                                @if (! empty($utm['utm_term']))
                                    <tr>
                                        <th class="py-1 bg-light">Term / Keyword</th>
                                        <td class="py-1">{{ $utm['utm_term'] }}</td>
                                    </tr>
                                @endif
                                @if (! empty($utm['landing_page']))
                                    <tr>
                                        <th class="py-1 bg-light">Landing Page</th>
                                        <td class="py-1 text-truncate" style="max-width: 200px;" title="{{ $utm['landing_page'] }}">/{{ ltrim($utm['landing_page'], '/') }}</td>
                                    </tr>
                                @endif
                                @if (! empty($utm['fbclid']) || ! empty($utm['gclid']) || ! empty($utm['ttclid']) || ! empty($order->tracking['gclid']) || ! empty($order->tracking['fbclid']) || ! empty($order->tracking['fbc']))
                                    <tr>
                                        <th class="py-1 bg-light">Click ID</th>
                                        <td class="py-1">
                                            @if (! empty($utm['fbclid']) || ! empty($order->tracking['fbclid']) || ! empty($order->tracking['fbc'])) <span class="badge badge-info">FBCLID</span> @endif
                                            @if (! empty($utm['gclid']) || ! empty($order->tracking['gclid'])) <span class="badge badge-success">GCLID</span> @endif
                                            @if (! empty($utm['ttclid']) || ! empty($order->tracking['ttclid'])) <span class="badge badge-dark">TTCLID</span> @endif
                                        </td>
                                    </tr>
                                @endif
                                @if (! empty($utm['captured_at']))
                                    <tr>
                                        <th class="py-1 bg-light">Attributed At</th>
                                        <td class="py-1 text-muted">{{ \Illuminate\Support\Carbon::parse($utm['captured_at'])->format('d-M-Y h:i A') }}</td>
                                    </tr>
                                @endif
                            </tbody>
                        </table>
                    @endif

                    @if ($order->utm_source_is_estimated)
                        <div class="small text-muted mt-2">
                            @if ($order->utm_source_evidence === 'multiple_platform_cookies')
                                Multiple platform cookies were found; the referring source cannot be distinguished.
                            @else
                                Estimated from {{ \Illuminate\Support\Str::headline($order->utm_source_evidence) }}. This signal does not confirm that the customer arrived from this platform or a paid advertisement.
                            @endif
                        </div>
                    @endif

                    @if (empty($order->utm_campaign) || empty($source))
                        <div class="alert alert-warning text-dark mt-3 mb-0" role="status">
                            <strong>{{ ($utmDiagnostics['browser_storage']['cookies'] ?? null) === false ? 'Cookies are unavailable in the customer’s browser' : 'Customer privacy or cookie settings may have limited campaign tracking' }}</strong>
                            <ul class="mt-2 mb-2 pl-3">
                                @forelse (($utmDiagnostics['reasons'] ?? []) as $reason)
                                    <li>{{ $reason }}</li>
                                @empty
                                    <li>{{ empty($utm) && empty($source) ? 'No campaign data is stored on this order.' : 'The stored attribution is missing a campaign name or traffic source.' }}</li>
                                    <li>Capture diagnostics were not recorded when this order was placed. The exact reason cannot be determined from this record.</li>
                                @endforelse
                            </ul>
                            @if (isset($utmDiagnostics['browser_report_received']))
                                <div>Browser capture report: {{ $utmDiagnostics['browser_report_received'] ? 'received' : 'not received' }}.</div>
                            @endif
                            @if (! empty($utmDiagnostics['referrer_host']))
                                <div>Reported referrer: {{ $utmDiagnostics['referrer_host'] }}.</div>
                            @endif
                            <details class="mt-2">
                                <summary>Possible causes when no campaign was supplied</summary>
                                <ul class="mt-2 mb-0 pl-3">
                                    <li>A direct visit, bookmark, shared link, or advertisement without UTM campaign tags.</li>
                                    <li>A redirect, short link, or navigation step removed campaign parameters before capture.</li>
                                    <li>The advertising link contained empty tags or unresolved campaign placeholders.</li>
                                    <li>Cookies or browser storage were blocked, cleared, expired, or unavailable.</li>
                                    <li>Cookie encryption keys or session settings changed, making older stored attribution unreadable.</li>
                                    <li>The customer switched browser, device, or domain without transferring attribution.</li>
                                    <li>The capture script was blocked, failed to load, or was missing from an older cached page.</li>
                                    <li>An API or external storefront did not send attribution with checkout.</li>
                                    <li>A browser or referrer policy omitted the original referral information.</li>
                                    <li>Only a click ID or referral source was provided; neither supplies the campaign name.</li>
                                </ul>
                                <div class="mt-2">These are possibilities, not confirmed causes unless reported above. Missing campaign values cannot be reconstructed reliably.</div>
                            </details>
                        </div>
                    @endif

                    @if (! empty($utmDiagnostics['sources']))
                        <div class="small text-muted mt-2">
                            Recovered from: {{ collect($utmDiagnostics['sources'])->map(fn ($captureSource) => \Illuminate\Support\Str::headline($captureSource))->implode(', ') }}.
                        </div>
                    @endif
                    @if (! empty($utmDiagnostics['checked_sources']))
                        <details class="small text-muted mt-2">
                            <summary>Attribution capture checks</summary>
                            <ul class="mt-2 mb-0 pl-3">
                                @foreach ($utmDiagnostics['checked_sources'] as $captureSource => $captureResult)
                                    <li>{{ \Illuminate\Support\Str::headline($captureSource) }}: {{ \Illuminate\Support\Str::headline($captureResult) }}</li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </div>
            </div>
            @endif
        @endif
        @if (setting('show_option')->order_status_confirmation ?? false)
            <div class="modal fade" id="editOrderStatusConfirmModal" tabindex="-1" role="dialog"
                aria-labelledby="editOrderStatusConfirmModalLabel" aria-hidden="true" wire:ignore>
                <div class="modal-dialog modal-dialog-centered" role="document">
                    <div class="modal-content rounded-0">
                        <div class="p-3 modal-header bg-primary text-white">
                            <h5 class="mb-0 modal-title font-weight-bold text-white" id="editOrderStatusConfirmModalLabel">Confirm Status Change</h5>
                            <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="p-4 modal-body text-center">
                            <i class="fa fa-exclamation-triangle text-warning fa-3x mb-3"></i>
                            <p class="mb-0 text-dark" id="editOrderStatusConfirmModalMessage" style="font-size: 15px;"></p>
                        </div>
                        <div class="p-2 modal-footer justify-content-center">
                            <button type="button" class="btn btn-secondary btn-sm px-3" data-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-primary btn-sm px-4 font-weight-bold" id="editOrderStatusConfirmBtn">Confirm Change</button>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>
@push('scripts')
    <script>
        @if (setting('show_option')->order_status_confirmation ?? false)
            var previousSelectStatus = '{{ $order->status }}';
            var editStatusConfirmed = false;
            var pendingEditStatus = '';

            $(document).on('focusin mousedown', '#status', function() {
                previousSelectStatus = $(this).val();
            });

            $(document).on('change', '#status', function(e) {
                var newStatus = $(this).val();
                if (newStatus === previousSelectStatus) {
                    return;
                }

                pendingEditStatus = newStatus;
                editStatusConfirmed = false;

                var msg = 'Are you sure you want to change order status';
                if (previousSelectStatus) {
                    msg += ' from <span class="badge badge-light border">' + previousSelectStatus + '</span>';
                }
                msg += ' to <span class="badge badge-primary">' + newStatus + '</span>?';

                $('#editOrderStatusConfirmModalMessage').html(msg);
                $('#editOrderStatusConfirmModal').modal('show');
            });

            $('#editOrderStatusConfirmBtn').on('click', function() {
                editStatusConfirmed = true;
                previousSelectStatus = pendingEditStatus;
                $('#editOrderStatusConfirmModal').modal('hide');
            });

            $('#editOrderStatusConfirmModal').on('hidden.bs.modal', function() {
                if (!editStatusConfirmed) {
                    $('#status').val(previousSelectStatus);
                    if (typeof @this !== 'undefined') {
                        @this.set('status', previousSelectStatus);
                    }
                }
                pendingEditStatus = '';
                editStatusConfirmed = false;
            });
        @endif

        function selector() {
            // Check if Select2 is available and element exists
            if (typeof $.fn.select2 === 'undefined') {
                // Select2 not loaded yet, wait and retry
                setTimeout(selector, 100);
                return;
            }

            const $selector = $('[selector]');
            if ($selector.length === 0) {
                // No selector element found, nothing to initialize
                return;
            }

            // Initialize Select2 if not already initialized
            if (!$selector.hasClass('select2-hidden-accessible')) {
                $selector.select2();
            }

            // Remove existing change handlers to prevent duplicates
            $selector.off('change.select2-init');

            // Add change handler
            $selector.on('change.select2-init', function() {
                @this.set('area_id', this.value);
            });
        }

        // Initialize when DOM is ready
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', selector);
        } else {
            selector();
        }

        // Also initialize after Livewire updates
        if (typeof Livewire !== 'undefined') {
            Livewire.hook('morphed', function() {
                setTimeout(selector, 50);
            });
        }
    </script>
@endpush

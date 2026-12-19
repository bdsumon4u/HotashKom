<div class="tab-pane active" id="item-courier" role="tabpanel">
    <div class="form-row">
        @php
            $Pathao = optional($Pathao ?? null);
        @endphp
        <div class="form-group col-md-auto">
            <div class="checkbox checkbox-secondary">
                <input type="hidden" name="Pathao[enabled]" value="0">
                <x-checkbox id="Pathao" name="Pathao[enabled]" value="1" :checked="!!$Pathao->enabled" />
                <x-label for="Pathao" />
            </div>
        </div>
        <div class="form-group col-md-auto">
            <x-input name="Pathao[username]" :value="$Pathao->username" placeholder="Type Pathao username here" />
            <x-error field="Pathao[username]" />
        </div>
        <div class="form-group col-md-auto">
            <x-input type="password" name="Pathao[password]" :value="$Pathao->password"
                placeholder="Type Pathao password here" />
            <x-error field="Pathao[password]" />
        </div>
        <div class="form-group col-md-auto">
            <x-input name="Pathao[client_id]" :value="$Pathao->client_id" placeholder="Type API client_id here" />
            <x-error field="Pathao[client_id]" />
        </div>
        <div class="form-group col-md-auto">
            <x-input name="Pathao[client_secret]" :value="$Pathao->client_secret" placeholder="Type API client_secret here" />
            <x-error field="Pathao[client_secret]" />
        </div>
        <div class="form-group col-md-auto">
            <x-input name="Pathao[store_id]" :value="$Pathao->store_id" placeholder="Type store_id here" />
            <x-error field="Pathao[store_id]" />
        </div>
        <div class="form-group col-md-auto">
            <div class="checkbox checkbox-secondary">
                <input type="hidden" name="Pathao[user_selects_city_area]" value="0">
                <x-checkbox id="PathaoUserSelectsCityArea" name="Pathao[user_selects_city_area]" value="1" :checked="!!($Pathao->user_selects_city_area ?? false)" />
                <x-label for="PathaoUserSelectsCityArea">User selects city and area during checkout</x-label>
            </div>
        </div>
        <div class="form-group col-md-auto">
            <div class="checkbox checkbox-secondary">
                <input type="hidden" name="Pathao[user_required_city_area]" value="0">
                <x-checkbox id="PathaoUserRequiredCityArea" name="Pathao[user_required_city_area]" value="1" :checked="!!($Pathao->user_required_city_area ?? false)" />
                <x-label for="PathaoUserRequiredCityArea">User required city and area during checkout</x-label>
            </div>
        </div>
        <div class="form-group col-md-12">
            <small class="text-muted">Webhook URL: <code>{{ url('api/pathao-webhook') }}</code></small>
        </div>
    </div>
    <div class="form-row">
        @php
            $SteadFast = optional($SteadFast ?? null);
        @endphp
        <div class="form-group col-md-auto">
            <div class="checkbox checkbox-secondary">
                <input type="hidden" name="SteadFast[enabled]" value="0">
                <x-checkbox id="SteadFast" name="SteadFast[enabled]" value="1" :checked="!!$SteadFast->enabled" />
                <x-label for="SteadFast" />
            </div>
        </div>
        <div class="form-group col-md-auto">
            <x-input name="SteadFast[key]" :value="$SteadFast->key" placeholder="Type API key here" />
            <x-error field="SteadFast[key]" />
        </div>
        <div class="form-group col-md-auto">
            <x-input name="SteadFast[secret]" :value="$SteadFast->secret" placeholder="Type API secret here" />
            <x-error field="SteadFast[secret]" />
        </div>
        <div class="form-group col-md-12">
            <small class="text-muted">Webhook URL: <code>{{ url('api/steadfast-webhook') }}</code></small>
        </div>
    </div>
    <div class="form-row">
        @php
            $Paperfly = optional($Paperfly ?? null);
        @endphp
        <div class="form-group col-md-auto">
            <div class="checkbox checkbox-secondary">
                <input type="hidden" name="Paperfly[enabled]" value="0">
                <x-checkbox id="Paperfly" name="Paperfly[enabled]" value="1" :checked="!!$Paperfly->enabled" />
                <x-label for="Paperfly" />
            </div>
        </div>
        <div class="form-group col-md-auto">
            <x-input name="Paperfly[username]" :value="$Paperfly->username" placeholder="Type Paperfly username here" />
            <x-error field="Paperfly[username]" />
        </div>
        <div class="form-group col-md-auto">
            <x-input type="password" name="Paperfly[password]" :value="$Paperfly->password"
                placeholder="Type Paperfly password here" />
            <x-error field="Paperfly[password]" />
        </div>
        <div class="form-group col-md-auto">
            <x-input name="Paperfly[store_name]" :value="$Paperfly->store_name" placeholder="Type Paperfly storeName here" />
            <x-error field="Paperfly[store_name]" />
        </div>
        <div class="form-group col-md-auto">
            <x-input name="Paperfly[key]" :value="$Paperfly->key ?? 'Paperfly_~La?Rj73FcLm'" placeholder="Type paperflykey here" />
            <x-error field="Paperfly[key]" />
        </div>
        <div class="form-group col-md-auto">
            <x-input name="Paperfly[webhook_secret]" :value="$Paperfly->webhook_secret" placeholder="Type webhook secret key here" />
            <x-error field="Paperfly[webhook_secret]" />
        </div>
        <div class="form-group col-md-12">
            <small class="text-muted">Webhook URL: <code>{{ url('api/paperfly-webhook') }}</code></small>
        </div>
    </div>
    @if (config('redx.enabled'))
        <div class="form-row">
            <div class="form-group col-md-12">
                <small class="text-muted">Redx Webhook URL: <code>{{ url('api/redx-webhook') }}</code></small>
            </div>
        </div>
    @endif
</div>

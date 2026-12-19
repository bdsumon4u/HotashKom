<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SettingRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        if ($this->isMethod('GET')) {
            return [];
        }

        if ($this->get('tab') == 'company') {
            return [
                'logo' => ['sometimes', 'array'],
                'logo.*' => ['nullable', 'image'],
                'company' => ['required', 'array'],
                'company.name' => ['required'],
                'company.contact_name' => ['required'],
                'company.email' => ['required'],
                'company.phone' => ['required'],
                'company.whatsapp' => ['nullable'],
                'company.tagline' => ['required'],
                'company.address' => ['required'],
                'company.office_time' => ['required'],
                'company.messenger' => ['nullable'],
                'company.gmap_ecode' => ['nullable'],
                'company.dev_name' => ['nullable'],
                'company.dev_link' => ['nullable'],
                'company.home_heading' => ['nullable', 'string', 'max:255'],
                'company.seo_title' => ['nullable', 'string', 'max:255'],
                'company.meta_description' => ['nullable', 'string', 'max:500'],
                'call_for_order' => ['required'],
                'social' => ['required', 'array'],
            ];
        }

        if ($this->get('tab') == 'delivery') {
            return [
                'delivery_areas' => 'required|array|min:1',
                'delivery_areas.*.name' => 'required|string|max:255',
                'delivery_areas.*.cost' => 'required|integer|min:0',
                'default_delivery_area' => 'required|integer',
                'delivery_text' => 'sometimes',
                'free_delivery' => 'sometimes',
                'show_option' => 'required|array',
            ];
        }

        if ($this->get('tab') == 'analytics') {
            return [
                'gtm_id' => 'sometimes',
                'pixel_ids' => 'sometimes',
                'meta_pixel' => 'sometimes',
                'scripts' => 'sometimes',
            ];
        }

        if ($this->get('tab') == 'courier') {
            return [
                'Pathao' => 'required|array',
                'SteadFast' => 'required|array',
                'Paperfly' => 'required|array',
            ];
        }

        if ($this->get('tab') == 'sms') {
            return [
                'ElitBuzz' => 'required|array',
                'BDWebs' => 'required|array',
                'SMSTemplates' => 'required|array',
                'show_option' => 'required|array',
            ];
        }

        if ($this->get('tab') == 'fraud') {
            return [
                'fraud' => 'required|array',
            ];
        }

        if ($this->get('tab') == 'color') {
            $rules = [];
            foreach (['topbar', 'header', 'search', 'navbar', 'category_menu', 'section', 'badge', 'footer', 'primary', 'add_to_cart', 'order_now'] as $key) {
                $rules['color.'.$key] = 'required|array';
                foreach (['background_color', 'background_hover', 'text_color', 'text_hover'] as $color) {
                    $rules['color.'.$key.'.'.$color] = ['required', 'regex:/^#([a-f0-9]{6}|[a-f0-9]{3})$/i'];
                }
            }

            return $rules;
        }

        if (in_array($this->get('tab'), ['categories', 'brands'])) {
            return [
                'show_option' => 'required|array',
            ];
        }

        return [
            'products_page' => 'required|array',
            'related_products' => 'required|array',
            'scroll_text' => 'nullable',
            'show_option' => ['required', 'array', function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_array($value) && array_key_exists('allow_overselling', $value) && ! in_array($value['allow_overselling'], [true, false, 0, 1, '0', '1'], true)) {
                    $fail('Allow overselling must be enabled or disabled.');
                }
                if (is_array($value) && array_key_exists('ordernow_is_onetime', $value) && ! in_array($value['ordernow_is_onetime'], [true, false, 0, 1, '0', '1'], true)) {
                    $fail('Order Now is one-time must be enabled or disabled.');
                }
            }],
            'discount_text' => 'nullable',
            'services' => 'required|array',
        ];
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;

class OrderController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * @return Response
     */
    public function __invoke(Request $request)
    {
        $_start = Date::parse(\request('start_d'));
        $_end = Date::parse(\request('end_d'));

        $orders = Order::with(['admin', 'latestOrderNote.admin'])->withCount('orderNotes');
        if (strtolower((string) $request->type) === 'online') {
            $orders->where('orders.type', Order::ONLINE);
        } elseif (strtolower((string) $request->type) === 'manual') {
            $orders->where('orders.type', Order::MANUAL);
        }

        if ($request->user_id) {
            $orders->where('orders.user_id', $request->user_id);
        }

        if ($request->phone) {
            $orders->where('orders.phone', $request->phone);
        }

        // Check if any search is active in DataTables
        $hasSearch = ! empty($request->input('search.value'));

        // Check if any column has a search value
        if (is_array($request->input('columns'))) {
            foreach ($request->input('columns') as $column) {
                if ($column['name'] === 'products') {
                    continue;
                }
                if (! empty($column['search']['value'] ?? '')) {
                    $hasSearch = true;
                    break;
                }
            }
        }

        // Only apply status filter if no search is active
        if ($request->status && ! $hasSearch) {
            $orders->where('orders.status', $request->status);
        }

        if ($request->staff_id && ! (setting('show_option')->show_others_orders ?? false)) {
            $orders->where('orders.admin_id', $request->staff_id);
        }

        if ($request->has('start_d') && $request->has('end_d')) {
            $dateType = request('date_type', 'status_at');
            $dateRange = [
                $_start->copy()->startOfDay()->toDateTimeString(),
                $_end->copy()->endOfDay()->toDateTimeString(),
            ];

            $orders->when(
                $dateType === 'confirmed_at',
                fn ($q) => $q->where(fn ($subQuery) => $subQuery->whereBetween('orders.created_at', $dateRange)->orWhereBetween('orders.confirmed_at', $dateRange)),
                fn ($q) => $q->whereBetween('orders.'.$dateType, $dateRange)
            );
        }

        if ($request->shipped_at) {
            $shippedDate = Date::parse($request->shipped_at);
            $orders->whereNotNull('orders.shipped_at')
                ->whereBetween('orders.shipped_at', [
                    $shippedDate->startOfDay()->toDateTimeString(),
                    $shippedDate->endOfDay()->toDateTimeString(),
                ]);
        }

        if ($request->returned_at) {
            $returnedDate = Date::parse($request->returned_at);
            $orders->whereNotNull('orders.returned_at')
                ->whereBetween('orders.returned_at', [
                    $returnedDate->startOfDay()->toDateTimeString(),
                    $returnedDate->endOfDay()->toDateTimeString(),
                ]);
        }

        $orders = $orders->when($request->role_id == Admin::SALESMAN, function ($orders): void {
            $orders->where('orders.admin_id', request('admin_id'));
        });
        $orders = $orders->when(! $request->has('order'), function ($orders): void {
            $orders->latest('orders.id');
        });

        if (isOninda()) {
            $orders->leftJoin('users', 'orders.user_id', '=', 'users.id')
                ->select([
                    'orders.*',
                    'users.domain',
                    'users.shop_name',
                    'users.order_prefix',
                    'users.name as reseller_name',
                    'users.phone_number as reseller_phone',
                    'users.email as reseller_email',
                ]);
        }

        $salesmans = Admin::where('role_id', Admin::SALESMAN)->get(['id', 'name'])->pluck('name', 'id');

        $dt = DataTables::of($orders)
            ->addIndexColumn()
            ->setRowAttr([
                'style' => function ($row) {
                    if ($row->data['is_fraud'] ?? false) {
                        return 'background: #ff9e9e';
                    }
                    if (! ($row->data['is_fraud'] ?? false) && ($row->data['is_repeat'] ?? false)) {
                        return 'background: #ffeeaa';
                    }
                },
            ])
            ->editColumn('id', function ($row): string {
                $idHtml = '<a class="px-2 btn btn-light btn-sm text-nowrap" href="'.route('admin.orders.edit', $row->id).'">'.$row->id.'<i class="ml-1 fa fa-eye"></i></a>';
                if ($source = $row->utm_source) {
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
                    $campaign = $row->utm_campaign ? ' title="Campaign: '.e($row->utm_campaign).'"' : '';
                    if ($row->utm_source_is_estimated) {
                        $sourceLabel .= ' (estimated)';
                    }

                    $idHtml .= '<div class="mt-1"><span class="badge '.$badgeClass.'"'.$campaign.' style="font-size: 10px;">'.e($sourceLabel).'</span></div>';
                }

                return $idHtml;
            })
            ->editColumn('source_id', function ($row): string {
                if (! $row->source_id) {
                    return '';
                }

                if (isOninda()) {
                    $id = $row->order_prefix.$row->source_id;
                    $url = request()->getScheme().'://'.$row->domain.'/track-order?order='.$row->source_id;

                    return '<a target="_blank" title="'.$row->shop_name.'" class="px-2 btn btn-light btn-sm text-nowrap" href="'.$url.'">'.$id.'<i class="ml-1 fa fa-eye"></i></a>';
                }

                if (isReseller()) {
                    $url = config('app.oninda_url').'/track-order?order='.$row->source_id;

                    return '<a target="_blank" class="px-2 btn btn-light btn-sm text-nowrap" href="'.$url.'">'.$row->source_id.'<i class="ml-1 fa fa-eye"></i></a>';
                }

                return '';
            })
            ->editColumn('created_at', fn ($row): string => "<div class='text-nowrap'>".$row->created_at->format('d-M-Y').'<br>'.$row->created_at->format('h:i A').'</div>')
            ->editColumn('updated_at', fn ($row): string => "<div class='text-nowrap'>".$row->updated_at->format('d-M-Y').'<br>'.$row->updated_at->format('h:i A').'</div>')
            ->addColumn('amount', fn ($row): int => $row->condition)
            ->editColumn('status', function ($row) {
                $return = '<select data-id="'.$row->id.'" data-status="'.$row->status.'" class="status-column form-control-sm">';
                foreach (config('app.orders', []) as $status) {
                    $selected = $status === $row->status ? 'selected' : '';
                    $return .= '<option value="'.$status.'" '.$this->isDisabled($row, $status).' '.$selected.'>'.$status.'</option>';
                }

                return $return.'</select>';
            })
            ->addColumn('checkbox', fn ($row): string => '<input type="checkbox" class="form-control" name="order_id[]" value="'.$row->id.'" '.$this->isDisabled($row).' style="min-height: 20px;min-width: 20px;max-height: 20px;max-width: 20px;">')
            ->editColumn('reseller', function ($row): string {
                if ($row->user_id && $row->reseller_name) {
                    $resellerPhone = $row->reseller_phone ? without88($row->reseller_phone) : '';
                    $phoneHtml = $resellerPhone ? "<div style='white-space:nowrap;'><i class='mr-1 fa fa-phone'></i><a href='tel:{$row->reseller_phone}'>{$resellerPhone}</a></div>" : '';
                    $shopHtml = $row->shop_name ? "<div style='white-space:nowrap;'><i class='mr-1 fa fa-shopping-bag'></i>".e($row->shop_name).'</div>' : '';

                    return "
                        <div>
                            <div style='white-space:nowrap;'><i class='mr-1 fa fa-user'></i>".e($row->reseller_name)."</div>
                            {$shopHtml}
                            {$phoneHtml}
                        </div>";
                }

                return '';
            })
            ->editColumn('customer', function ($row): string {
                $customerNote = $row->note
                    ? "<div class='text-danger'><i class='mr-1 fa fa-sticky-note-o'></i>".e($row->note).'</div>'
                    : '';

                $latestAdminNote = '';
                if ($row->latestOrderNote) {
                    $latestAdminNote = "<div class='mt-1 text-info'><i class='mr-1 fa fa-user-secret'></i><strong>".
                        e($row->latestOrderNote->admin->name ?? 'System').':</strong> '.
                        e($row->latestOrderNote->note).'</div>';
                }

                $nonLoadedNotesCount = $row->order_notes_count - 1;
                $seeMoreButton = $nonLoadedNotesCount > 0
                    ? "<button type='button' class='px-1 py-0 btn btn-link btn-sm text-primary js-order-notes-modal' data-order-id='{$row->id}' title='See all admin notes'>+{$nonLoadedNotesCount} more notes...</button>"
                    : '';

                return "
                    <div>
                        <div style='white-space:nowrap;'><i class='mr-1 fa fa-user'></i>{$row->name}</div>
                        <div style='white-space:nowrap;'><i class='mr-1 fa fa-phone'></i><a href='tel:{$row->phone}'>".without88($row->phone)."</a></div>
                        <div><i class='mr-1 fa fa-map-marker'></i>{$row->address}</div>
                        {$customerNote}
                        {$latestAdminNote}
                        {$seeMoreButton}
                    </div>";
            })
            ->editColumn('products', function ($row) {
                $products = '<ul style="list-style: none; padding-left: 1rem;">';
                foreach ((array) ($row->products) ?? [] as $product) {
                    $imageUrl = $product->image ?? '';
                    if ($imageUrl) {
                        $imageSrc = storage_url($imageUrl);
                        $imageHtml = "<img src='{$imageSrc}' alt='{$product->name}' style='width: 40px; height: 40px; object-fit: cover; margin-left: 4px; margin-right: 8px; vertical-align: middle; border-radius: 4px;' />";
                    } else {
                        $imageHtml = '';
                    }
                    $products .= "<li style='margin-bottom: 12px;'><div style='display: flex; align-items: center; margin-bottom: 4px;'>".($product->quantity ?? 1)." x {$imageHtml}</div><div><a class='text-underline' href='".route('products.show', $product->slug)."' target='_blank'>{$product->name}</a></div></li>";
                }

                return $products.'</ul>';
            })
            ->addColumn('courier', function ($row) {
                $link = '';
                $selected = ($row->data['courier'] ?? false) ? $row->data['courier'] : 'Other';

                $return = '<select data-id="'.$row->id.'" onchange="changeCourier" class="courier-column form-control-sm">';
                foreach (couriers() as $provider) {
                    $return .= '<option value="'.$provider.'" '.($provider == $selected ? 'selected' : '').' '.$this->isDisabled($row).'>'.$provider.'</option>';
                }
                $return .= '</select>';

                if (! ($row->data['courier'] ?? false)) {
                    return $return;
                }

                if ($row->data['courier'] == 'Pathao') {
                    // append city, area and weight
                    $return .= '<div style="white-space: nowrap;">City: '.($row->data['city_name'] ?? '<strong class="text-danger">N/A</strong>').'</div>';
                    $return .= '<div style="white-space: nowrap;">Area: '.($row->data['area_name'] ?? '<strong class="text-danger">N/A</strong>').'</div>';
                    $return .= '<div style="white-space: nowrap;">Weight: '.($row->data['weight'] ?? '0.5').' kg</div>';

                    $link = 'https://merchant.pathao.com/tracking?consignment_id='.($row->data['consignment_id'] ?? '').'&phone='.Str::after($row->phone, '+88');
                } elseif ($row->data['courier'] == 'Redx') {
                    // append area and weight
                    $return .= '<div style="white-space: nowrap;">Area: '.($row->data['area_name'] ?? '<strong class="text-danger">N/A</strong>').'</div>';
                    $return .= '<div style="white-space: nowrap;">Weight: '.($row->data['weight'] ?? '500').' gm</div>';
                    $link = 'https://redx.com.bd/track-global-parcel/?trackingId='.($row->data['consignment_id'] ?? '');
                } elseif ($row->data['courier'] == 'SteadFast') {
                    $link = 'https://www.steadfast.com.bd/user/consignment/'.($row->data['consignment_id'] ?? '');
                } elseif ($row->data['courier'] == 'Paperfly') {
                    $return .= '<div style="white-space: nowrap;">City: '.($row->data['city_name'] ?? '<strong class="text-danger">N/A</strong>').'</div>';
                    $return .= '<div style="white-space: nowrap;">Area: '.($row->data['area_name'] ?? '<strong class="text-danger">N/A</strong>').'</div>';
                    $return .= '<div style="white-space: nowrap;">Weight: '.($row->data['weight'] ?? '0.5').' kg</div>';
                    $link = 'https://go.paperfly.com.bd/';
                }

                if ($cid = $row->data['consignment_id'] ?? false) {
                    $return .= '<div style="white-space: nowrap;">C.ID: <a href="'.$link.'" target="_blank">'.$cid.'</a></div>';
                } elseif ($row->data['courier'] != 'Other') {
                    $return .= '<a href="'.route('admin.orders.booking', ['order_id' => $row->id]).'" class="btn btn-sm btn-primary">Submit</a>';
                }

                return $return.'<div style="white-space: nowrap; display: none;">Tracking Code: <a href="https://www.steadfast.com.bd/?tracking_code=" target="_blank"></a></div>'.(isset($row->data['tracking_message']) ? '<div>'.$row->data['tracking_message'].'</div>' : '');
            })
            ->filterColumn('reseller', function ($query, $keyword): void {
                $query->where(function ($q) use ($keyword): void {
                    $q->where('users.name', 'like', '%'.$keyword.'%')
                        ->orWhere('users.shop_name', 'like', '%'.$keyword.'%')
                        ->orWhere('users.phone_number', 'like', '%'.$keyword.'%');
                });
            })
            ->filterColumn('customer', function ($query, $keyword): void {
                $query->where(function ($q) use ($keyword): void {
                    $q->where('orders.name', 'like', '%'.$keyword.'%')
                        ->orWhere('orders.phone', 'like', '%'.$keyword.'%')
                        ->orWhere('orders.address', 'like', '%'.$keyword.'%');
                });
            })
            ->filterColumn('products', function ($query, $keyword): void {
                $query->where('orders.products', 'like', '%'.$keyword.'%');
            })
            ->filterColumn('courier', function ($query, $keyword): void {
                $query->where('orders.data->courier', 'like', '%'.$keyword.'%')
                    ->orWhere('orders.data->consignment_id', 'like', '%'.$keyword.'%');
            });

        if (isOninda()) {
            $dt = $dt->filterColumn('source_id', function ($query, $keyword): void {
                // Handle cases: only prefix, only order_id, or both
                if (preg_match('/^([^\d]+)(\d+)$/', $keyword, $matches)) {
                    // Both prefix and order_id present
                    $prefix = $matches[1];
                    $orderId = $matches[2];
                    $query->where('users.order_prefix', $prefix)
                        ->where('orders.source_id', $orderId);
                } elseif (preg_match('/^[^\d]+$/', $keyword)) {
                    // Only prefix present
                    $query->where('users.order_prefix', $keyword);
                } elseif (preg_match('/^\d+$/', $keyword)) {
                    // Only order_id present
                    $query->where('orders.source_id', $keyword);
                } else {
                    // Fallback: partial match
                    $query->where('orders.source_id', 'like', "%$keyword%");
                }
            });
        }

        $dt = $dt->editColumn('staff', function ($row) use ($salesmans) {
            $return = '<select data-id="'.$row->id.'" onchange="changeStaff" class="staff-column form-control-sm">';
            if (! isset($salesmans[$row->admin_id])) {
                $return .= '<option value="'.$row->admin_id.'" selected '.$this->isDisabled($row).'>'.$row->admin->name.'</option>';
            }
            foreach ($salesmans as $id => $name) {
                $return .= '<option value="'.$id.'" '.($id == $row->admin_id ? 'selected' : '').' '.$this->isDisabled($row).'>'.$name.'</option>';
            }

            return $return.'</select>';
        })
            ->filterColumn('created_at', function ($query, $keyword): void {
                if (str_contains($keyword, ' - ')) {
                    [$start, $end] = explode(' - ', $keyword);
                    $query->whereBetween('orders.created_at', [
                        Date::parse($start)->startOfDay(),
                        Date::parse($end)->endOfDay(),
                    ]);
                }
            })
            ->addColumn('actions', function (Order $order) {
                $actions = '<div class="btn-group">';
                // if (isOninda() || ! $order->source_id) { // allow for every platform
                $actions .= '<a href="'.route('admin.orders.destroy', $order).'" data-action="delete" class="btn btn-sm btn-danger">Delete</a>';
                $actions .= '</div>';

                return $actions;
            });
        $rawColumns = ['checkbox', 'id', 'source_id', 'customer', 'products', 'status', 'courier', 'staff', 'created_at', 'updated_at', 'actions'];
        if (isOninda() && config('app.resell')) {
            $rawColumns[] = 'reseller';
        }

        $dt = $dt->rawColumns($rawColumns);

        return $dt->make(true);
    }

    private function isDisabled(Order $order, string $status = ''): string
    {
        if (config('app.oninda_url') && $order->source_id) {
            return 'disabled title="This order is managed by the Wholesaler"';
        }

        if ($status === '' || $status === '0') {
            return '';
        }

        if ($order->status === 'DELIVERED') {
            return $status !== 'RETURNED' ? 'disabled' : '';
        }

        if ($order->status === 'SHIPPING') {
            return ''; // Allow any status transition from SHIPPING
        }

        return $status === 'RETURNED' ? 'disabled' : '';
    }

    public function adminNotes(Order $order): JsonResponse
    {
        $orderNotes = $order->orderNotes()->with('admin')->latest()->get();
        $lastIndex = $orderNotes->count() - 1;

        return response()->json([
            'order_id' => $order->id,
            'html' => $orderNotes->values()->map(function ($orderNote, $index) use ($lastIndex): string {
                $adminName = e($orderNote->admin->name ?? 'System');
                $note = nl2br(e($orderNote->note));
                $time = $orderNote->created_at->format('d-M-Y h:i A');
                $separatorClass = $index === $lastIndex ? '' : ' border-bottom mb-2';

                return "<div class='py-1{$separatorClass}'>
                    <div class='mb-2 d-flex justify-content-between align-items-center'>
                        <div class='font-weight-bold text-dark'><i class='mr-1 fa fa-user'></i>{$adminName}</div>
                        <div class='small text-muted'><i class='mr-1 fa fa-clock-o'></i>{$time}</div>
                    </div>
                    <div class='text-dark' style='line-height: 1.6; font-size: 15px;'>{$note}</div>
                </div>";
            })->implode(''),
        ]);
    }
}

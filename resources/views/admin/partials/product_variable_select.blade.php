{{--
    Product variable picker for followup templates.

    Sits alongside the "+ Contact Name / + Phone / …" chips. Picking a product
    inserts a tag carrying the product id — {{product_name:12}} — which is
    resolved to the current name/price when the follow-up is created, so a
    renamed or re-synced product updates every template that references it.

    Expects $productVariables (a collection of App\Models\Product) from the
    controller. Renders nothing when the admin has no products yet.
--}}
@php
    // Assembled from halves: a literal "}}" inside a Blade echo would close it early.
    $tagOpen  = '{' . '{';
    $tagClose = '}' . '}';
@endphp
@if(!empty($productVariables) && count($productVariables))
    <select class="form-select form-select-sm product-variable-select"
            style="width:auto;max-width:190px;font-size:11px;padding:1px 22px 1px 8px;height:24px;"
            title="Insert a product name or price">
        <option value="">+ Product</option>
        <optgroup label="Product name">
            @foreach($productVariables as $variableProduct)
                <option value="{{ $tagOpen . 'product_name:' . $variableProduct->id . $tagClose }}">{{ $variableProduct->name }}</option>
            @endforeach
        </optgroup>
        <optgroup label="Product price">
            @foreach($productVariables as $variableProduct)
                <option value="{{ $tagOpen . 'product_price:' . $variableProduct->id . $tagClose }}">{{ $variableProduct->name }}</option>
            @endforeach
        </optgroup>
    </select>
@endif

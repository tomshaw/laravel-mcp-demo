<?php

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Office;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductLine;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed();
});

it('seeds every table with the expected number of rows', function () {
    expect(ProductLine::count())->toBe(7)
        ->and(Product::count())->toBe(110)
        ->and(Employee::count())->toBe(23)
        ->and(Customer::count())->toBe(122)
        ->and(Order::count())->toBe(326)
        ->and(OrderDetail::count())->toBe(2996)
        ->and(Office::count())->toBe(7)
        ->and(Payment::count())->toBe(273);
});

it('remaps foreign keys onto surrogate ids', function () {
    $product = Product::where('product_name', '1969 Harley Davidson Ultimate Chopper')->first();

    expect($product->productLine)->not->toBeNull()
        ->and($product->productLine->product_line)->toBe('Motorcycles');
});

it('resolves the self-referential employee hierarchy', function () {
    $president = Employee::where('job_title', 'President')->first();

    expect($president->manager)->toBeNull()
        ->and($president->reports)->not->toBeEmpty();

    $report = $president->reports->first();
    expect($report->manager->is($president))->toBeTrue();
});

it('links orders to customers and their line items to products', function () {
    $order = Order::has('orderDetails')->with('orderDetails.product', 'customer')->first();

    expect($order->customer)->toBeInstanceOf(Customer::class)
        ->and($order->orderDetails)->not->toBeEmpty()
        ->and($order->orderDetails->first()->product)->toBeInstanceOf(Product::class);
});

it('preserves escaped characters from the source data', function () {
    expect(Office::where('city', 'Paris')->value('address_line1'))
        ->toBe('43 Rue Jouffroy D\'abbans');
});

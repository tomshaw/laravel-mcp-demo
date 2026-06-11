<?php

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Office;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductLine;
use Illuminate\Database\QueryException;

it('builds a full order graph through the factories', function () {
    $detail = OrderDetail::factory()
        ->for(Order::factory()->for(Customer::factory()))
        ->for(Product::factory()->for(ProductLine::factory()))
        ->create();

    expect($detail->order)->toBeInstanceOf(Order::class)
        ->and($detail->order->customer)->toBeInstanceOf(Customer::class)
        ->and($detail->product)->toBeInstanceOf(Product::class)
        ->and($detail->product->productLine)->toBeInstanceOf(ProductLine::class);
});

it('casts the order status to an enum', function () {
    $order = Order::factory()->create(['status' => 'On Hold']);

    expect($order->refresh()->status)->toBe(OrderStatus::OnHold);
});

it('creates an employee within an office', function () {
    $employee = Employee::factory()->create();

    expect($employee->office)->toBeInstanceOf(Office::class);
});

it('keeps the product msrp at or above the buy price', function () {
    $product = Product::factory()->create();

    expect((float) $product->msrp)->toBeGreaterThanOrEqual((float) $product->buy_price);
});

it('forbids duplicate check numbers for the same customer', function () {
    $customer = Customer::factory()->create();
    Payment::factory()->for($customer)->create(['check_number' => 'CHK-1']);

    Payment::factory()->for($customer)->create(['check_number' => 'CHK-1']);
})->throws(QueryException::class);

it('forbids duplicate line numbers within the same order', function () {
    $order = Order::factory()->create();
    OrderDetail::factory()->for($order)->create(['order_line_number' => 1]);

    OrderDetail::factory()->for($order)->create(['order_line_number' => 1]);
})->throws(QueryException::class);

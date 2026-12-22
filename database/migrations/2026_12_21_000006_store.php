<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint as B;
use Illuminate\Support\Facades\Schema;

// Phase 11: stores at any unit, an item catalogue, an append-only stock ledger, serialised assets,
// requisitions with approval, issue and acknowledgement, inter-store transfers and stock counts.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained();
            $t->string('name', 120);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['unit_id', 'name']);
        });
        Schema::create('inventory_items', function (B $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('name', 160);
            $t->foreignId('category')->constrained('catalog');
            $t->foreignId('measure')->constrained('catalog');
            $t->boolean('serialised')->default(false);
            $t->unsignedInteger('reorder_level')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('assets', function (B $t) {
            $t->id();
            $t->foreignId('item_id')->constrained('inventory_items');
            $t->string('serial', 80);
            $t->foreignId('store_id')->nullable()->constrained('stores');
            $t->foreignId('unit_id')->nullable()->constrained();
            $t->string('state', 12);
            $t->timestamps();
            $t->unique(['item_id', 'serial']);
        });
        Schema::create('requisitions', function (B $t) {
            $t->id();
            $t->foreignId('unit_id')->constrained();
            $t->foreignId('store_id')->constrained('stores');
            $t->string('state', 12);
            $t->string('purpose', 300);
            foreach (['requested_by', 'approved_by', 'issued_by', 'received_by'] as $k) {
                $t->foreignId($k)->nullable()->constrained('users');
            }
            $t->timestamps();
            $t->index(['store_id', 'state']);
        });
        Schema::create('requisition_lines', function (B $t) {
            $t->id();
            $t->foreignId('requisition_id')->constrained('requisitions');
            $t->foreignId('item_id')->constrained('inventory_items');
            $t->unsignedInteger('quantity');
            $t->unsignedInteger('approved')->nullable();
            $t->unsignedInteger('issued')->nullable();
            $t->json('serials')->nullable();
            $t->unique(['requisition_id', 'item_id']);
        });
        Schema::create('stock_transfers', function (B $t) {
            $t->id();
            $t->foreignId('from_store')->constrained('stores');
            $t->foreignId('to_store')->constrained('stores');
            $t->string('state', 12);
            $t->json('lines');
            $t->foreignId('sent_by')->constrained('users');
            $t->foreignId('received_by')->nullable()->constrained('users');
            $t->timestamps();
        });
        Schema::create('stock_moves', function (B $t) {
            $t->id();
            $t->foreignId('store_id')->constrained('stores');
            $t->foreignId('item_id')->constrained('inventory_items');
            $t->integer('quantity');
            $t->string('kind', 14);
            $t->string('reference', 40)->nullable();
            $t->foreignId('reason')->nullable()->constrained('catalog');
            $t->string('note', 240)->nullable();
            $t->foreignId('asset_id')->nullable()->constrained('assets');
            $t->foreignId('officer')->constrained('users');
            $t->timestamp('created_at')->useCurrent();
            $t->index(['store_id', 'item_id']);
            $t->index(['created_at']);
        });
    }

    public function down(): void
    {
        foreach (['stock_moves', 'stock_transfers', 'requisition_lines', 'requisitions', 'assets', 'inventory_items', 'stores'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

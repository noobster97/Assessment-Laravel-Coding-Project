<?php

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;

class CheckProductData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'products:check {unique_key?}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check product data. Use products:check to see all, or products:check {unique_key} to see specific product';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $uniqueKey = $this->argument('unique_key');
        
        if ($uniqueKey) {
            // Show specific product
            $product = Product::where('unique_key', $uniqueKey)->first();
            
            if (!$product) {
                $this->error("Product with UNIQUE_KEY '{$uniqueKey}' not found.");
                return 1;
            }
            
            $this->info("Product Details for UNIQUE_KEY: {$uniqueKey}");
            $this->line("━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━");
            $this->line("Product Title: " . ($product->product_title ?? 'N/A'));
            $this->line("Style Number: " . ($product->style_number ?? 'N/A'));
            $this->line("Size: " . ($product->size ?? 'N/A'));
            $this->line("Color: " . ($product->color_name ?? 'N/A'));
            $this->line("Piece Price: $" . ($product->piece_price ?? '0.00'));
            $this->line("Created: " . $product->created_at->format('Y-m-d H:i:s'));
            $this->line("Updated: " . $product->updated_at->format('Y-m-d H:i:s'));
            
        } else {
            // Show summary
            $total = Product::count();
            $this->info("Total Products: {$total}");
            
            if ($total > 0) {
                $this->line("\nFirst 10 Products:");
                $this->line("━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━");
                
                $products = Product::take(10)->get();
                foreach ($products as $product) {
                    $this->line("UNIQUE_KEY: {$product->unique_key} | Price: $" . ($product->piece_price ?? '0.00') . " | Updated: " . $product->updated_at->format('H:i:s'));
                }
                
                if ($total > 10) {
                    $this->line("\n... and " . ($total - 10) . " more products");
                }
            }
        }
        
        return 0;
    }
}

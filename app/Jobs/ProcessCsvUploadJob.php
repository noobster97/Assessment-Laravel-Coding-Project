<?php

namespace App\Jobs;

use App\Models\CsvUpload;
use App\Models\Product;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

class ProcessCsvUploadJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public CsvUpload $csvUpload
    ) {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            // Update status to processing
            $this->csvUpload->update([
                'status' => CsvUpload::STATUS_PROCESSING,
            ]);

            // Get file path
            $filePath = Storage::path($this->csvUpload->file_path);

            if (!file_exists($filePath)) {
                throw new \Exception("File not found: {$filePath}");
            }

            // Open CSV file with auto-detection of line endings
            $handle = fopen($filePath, 'r');
            if ($handle === false) {
                throw new \Exception("Could not open file: {$filePath}");
            }

            // Try to detect delimiter by reading first line
            $firstLine = fgets($handle);
            rewind($handle);
            
            // Detect delimiter (comma, semicolon, or tab)
            $delimiter = ',';
            if (strpos($firstLine, ';') !== false && substr_count($firstLine, ';') > substr_count($firstLine, ',')) {
                $delimiter = ';';
            } elseif (strpos($firstLine, "\t") !== false) {
                $delimiter = "\t";
            }

            // Read header row with detected delimiter
            // Use a larger length limit to handle long header lines
            $headers = fgetcsv($handle, 10000, $delimiter);
            if ($headers === false || empty($headers)) {
                fclose($handle);
                throw new \Exception("Could not read CSV headers. Delimiter used: " . ($delimiter === "\t" ? "TAB" : $delimiter));
            }
            
            // Filter out empty headers (can happen with trailing delimiters)
            $headers = array_filter($headers, function($header) {
                return trim($header) !== '';
            });
            $headers = array_values($headers); // Re-index array
            
            // Handle empty headers array
            if (empty($headers) || (count($headers) === 1 && empty(trim($headers[0])))) {
                fclose($handle);
                throw new \Exception("CSV file appears to be empty or has no headers");
            }

            // Log raw headers immediately for debugging
            Log::info('Raw CSV Headers read', [
                'count' => count($headers),
                'headers' => $headers,
                'first_header_raw' => isset($headers[0]) ? bin2hex($headers[0]) : 'N/A'
            ]);

            // Normalize headers (trim, uppercase, and remove special characters)
            $originalHeaders = $headers; // Keep original for debugging
            $headers = array_map(function ($header) {
                // Clean the header: trim, uppercase, remove BOM and other invisible characters
                $header = trim($header);
                // Remove UTF-8 BOM if present
                $header = preg_replace('/^\xEF\xBB\xBF/', '', $header);
                // Remove any non-printable characters except spaces
                $header = preg_replace('/[\x00-\x1F\x7F]/', '', $header);
                // Normalize spaces (multiple spaces to single, trim)
                $header = preg_replace('/\s+/', ' ', trim($header));
                return strtoupper($header);
            }, $headers);
            
            // Log normalized headers for debugging
            Log::info('CSV Headers normalized', [
                'original' => $originalHeaders,
                'normalized' => $headers,
                'has_unique_key' => in_array('UNIQUE_KEY', $headers)
            ]);

            // Define required columns with possible variations
            // Try multiple matching strategies: exact match, case-insensitive, normalized
            $requiredColumns = [
                'UNIQUE_KEY' => ['UNIQUE_KEY', 'UNIQUE KEY', 'UNIQUEKEY', 'UNIQUE-KEY'],
                'PRODUCT_TITLE' => ['PRODUCT_TITLE', 'PRODUCT TITLE', 'PRODUCTTITLE', 'PRODUCT-TITLE'],
                'PRODUCT_DESCRIPTION' => ['PRODUCT_DESCRIPTION', 'PRODUCT DESCRIPTION', 'PRODUCTDESCRIPTION', 'PRODUCT-DESCRIPTION'],
                'STYLE#' => ['STYLE#', 'STYLE #', 'STYLE', 'STYLENUMBER', 'STYLE NUMBER'],
                'SANMAR_MAINFRAME_COLOR' => ['SANMAR_MAINFRAME_COLOR', 'SANMAR MAINFRAME COLOR', 'SANMARMAINFRAMECOLOR', 'SANMAR-MAINFRAME-COLOR'],
                'SIZE' => ['SIZE'],
                'COLOR_NAME' => ['COLOR_NAME', 'COLOR NAME', 'COLORNAME', 'COLOR-NAME'],
                'PIECE_PRICE' => ['PIECE_PRICE', 'PIECE PRICE', 'PIECEPRICE', 'PIECE-PRICE'],
            ];

            // Check if all required columns exist (with flexible matching)
            $missingColumns = [];
            $columnMapping = [];
            
            foreach ($requiredColumns as $standardName => $variations) {
                $found = false;
                $matchedHeader = null;
                
                // First try exact match with variations
                foreach ($variations as $variation) {
                    if (in_array($variation, $headers)) {
                        $columnMapping[$standardName] = $variation;
                        $matchedHeader = $variation;
                        $found = true;
                        break;
                    }
                }
                
                // If not found, try case-insensitive and normalized matching
                if (!$found) {
                    foreach ($headers as $header) {
                        $normalizedHeader = preg_replace('/[^A-Z0-9]/', '', $header); // Remove all non-alphanumeric
                        foreach ($variations as $variation) {
                            $normalizedVariation = preg_replace('/[^A-Z0-9]/', '', $variation);
                            if ($normalizedHeader === $normalizedVariation) {
                                $columnMapping[$standardName] = $header;
                                $matchedHeader = $header;
                                $found = true;
                                break 2;
                            }
                        }
                    }
                }
                
                if (!$found) {
                    $missingColumns[] = $standardName;
                } else {
                    Log::debug("Matched column: {$standardName} -> {$matchedHeader}");
                }
            }

            if (!empty($missingColumns)) {
                fclose($handle);
                // Create detailed error message
                $errorDetails = [
                    "Missing required columns: " . implode(', ', $missingColumns),
                    "Total headers found: " . count($headers),
                    "First 10 headers: " . implode(', ', array_slice($headers, 0, 10)),
                    "First 10 original headers: " . implode(', ', array_slice($originalHeaders, 0, 10)),
                ];
                $errorMsg = implode(" | ", $errorDetails);
                
                Log::error('CSV Header validation failed', [
                    'upload_id' => $this->csvUpload->id,
                    'missing' => $missingColumns,
                    'header_count' => count($headers),
                    'first_headers' => array_slice($headers, 0, 10),
                    'first_original' => array_slice($originalHeaders, 0, 10),
                    'all_headers' => $headers,
                    'all_original' => $originalHeaders
                ]);
                throw new \Exception($errorMsg);
            }

            // Count total rows (excluding header)
            $totalRows = 0;
            $tempHandle = fopen($filePath, 'r');
            fgetcsv($tempHandle, 0, $delimiter); // Skip header
            while (fgetcsv($tempHandle, 0, $delimiter) !== false) {
                $totalRows++;
            }
            fclose($tempHandle);

            $this->csvUpload->update(['total_rows' => $totalRows]);

            // Process rows
            $processedRows = 0;
            $rowNumber = 1; // Start from 1 (after header)

            while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
                $rowNumber++;

                try {
                    // Combine headers with row data
                    // Pad row if it has fewer columns than headers
                    if (count($row) < count($headers)) {
                        $row = array_pad($row, count($headers), '');
                    }
                    // Trim row if it has more columns than headers
                    if (count($row) > count($headers)) {
                        $row = array_slice($row, 0, count($headers));
                    }
                    $data = array_combine($headers, $row);

                    // Clean non-UTF-8 characters
                    $data = $this->cleanUtf8($data);

                    // Extract unique_key using column mapping
                    $uniqueKeyHeader = $columnMapping['UNIQUE_KEY'] ?? 'UNIQUE_KEY';
                    $uniqueKey = trim($data[$uniqueKeyHeader] ?? '');

                    if (empty($uniqueKey)) {
                        Log::warning("Row {$rowNumber}: Missing UNIQUE_KEY, skipping");
                        continue;
                    }

                    // Prepare product data using column mapping
                    $productData = [
                        'unique_key' => $uniqueKey,
                        'product_title' => $this->cleanValue($data[$columnMapping['PRODUCT_TITLE'] ?? 'PRODUCT_TITLE'] ?? null),
                        'product_description' => $this->cleanValue($data[$columnMapping['PRODUCT_DESCRIPTION'] ?? 'PRODUCT_DESCRIPTION'] ?? null),
                        'style_number' => $this->cleanValue($data[$columnMapping['STYLE#'] ?? 'STYLE#'] ?? null),
                        'sanmar_mainframe_color' => $this->cleanValue($data[$columnMapping['SANMAR_MAINFRAME_COLOR'] ?? 'SANMAR_MAINFRAME_COLOR'] ?? null),
                        'size' => $this->cleanValue($data[$columnMapping['SIZE'] ?? 'SIZE'] ?? null),
                        'color_name' => $this->cleanValue($data[$columnMapping['COLOR_NAME'] ?? 'COLOR_NAME'] ?? null),
                        'piece_price' => $this->parsePrice($data[$columnMapping['PIECE_PRICE'] ?? 'PIECE_PRICE'] ?? null),
                    ];

                    // UPSERT using updateOrCreate
                    Product::updateOrCreate(
                        ['unique_key' => $uniqueKey],
                        $productData
                    );

                    $processedRows++;

                    // Update progress every 10 rows
                    if ($processedRows % 10 === 0) {
                        $this->csvUpload->update(['processed_rows' => $processedRows]);
                    }
                } catch (\Exception $e) {
                    Log::error("Error processing row {$rowNumber}: " . $e->getMessage());
                    // Continue processing other rows
                }
            }

            fclose($handle);

            // Update final status
            $this->csvUpload->update([
                'status' => CsvUpload::STATUS_COMPLETED,
                'processed_rows' => $processedRows,
            ]);
        } catch (\Exception $e) {
            $errorMessage = $e->getMessage();
            Log::error("CSV processing failed", [
                'upload_id' => $this->csvUpload->id,
                'error' => $errorMessage,
                'trace' => $e->getTraceAsString()
            ]);
            
            // Save full error message (truncate if too long for database)
            $maxLength = 65535; // TEXT field max length
            if (strlen($errorMessage) > $maxLength) {
                $errorMessage = substr($errorMessage, 0, $maxLength - 3) . '...';
            }
            
            $this->csvUpload->update([
                'status' => CsvUpload::STATUS_FAILED,
                'error_message' => $errorMessage,
            ]);
        }
    }

    /**
     * Clean non-UTF-8 characters from data array
     */
    private function cleanUtf8(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                // Remove invalid UTF-8 characters using iconv
                $value = @iconv('UTF-8', 'UTF-8//IGNORE', $value);
                // Additional cleanup with mb_convert_encoding
                $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                // Remove any remaining control characters except newlines and tabs
                $value = preg_replace('/[\x00-\x08\x0B-\x0C\x0E-\x1F\x7F]/', '', $value);
                $data[$key] = $value;
            }
        }
        return $data;
    }

    /**
     * Clean and trim a value
     */
    private function cleanValue(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        return $value === '' ? null : $value;
    }

    /**
     * Parse price value
     */
    private function parsePrice(?string $value): ?float
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        
        // Remove currency symbols and clean
        $value = preg_replace('/[^0-9.]/', '', $value);
        
        if ($value === '' || $value === null) {
            return null;
        }
        
        $price = (float) $value;
        return $price > 0 ? $price : null;
    }
}

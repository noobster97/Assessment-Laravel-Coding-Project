# YoPrint CSV Upload System

A Laravel-based CSV file upload system with background processing, real-time status updates, and UPSERT functionality.

## Features

- ✅ **File Upload Interface** - Drag and drop or click to upload CSV files
- ✅ **Background Processing** - Files are processed asynchronously using queue jobs
- ✅ **Real-time Status Updates** - Status updates automatically every 2 seconds via polling
- ✅ **Upload History** - View all previous uploads with timestamps and status
- ✅ **Progress Tracking** - Visual progress bars showing processing progress
- ✅ **UPSERT Functionality** - Updates existing records based on UNIQUE_KEY
- ✅ **Idempotent Uploads** - Same file can be uploaded multiple times without duplicates
- ✅ **UTF-8 Cleaning** - Automatically cleans non-UTF-8 characters from CSV data
- ✅ **API Resources** - Uses Laravel API Resources (transformers) for clean API responses

## Requirements

- PHP >= 8.1
- Composer
- SQLite (or MySQL/PostgreSQL - configured to use SQLite by default)
- Node.js & NPM (for frontend assets, if needed)

## Installation

1. **Clone or navigate to the project directory**

2. **Install PHP dependencies**
   ```bash
   composer install
   ```

3. **Configure environment**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

4. **Configure database (SQLite)**
   - The `.env` file is already configured for SQLite
   - The database file will be created automatically at `database/database.sqlite`

5. **Run migrations**
   ```bash
   php artisan migrate
   ```

6. **Configure queue (Database Queue)**
   - The `.env` file is already set to use database queue: `QUEUE_CONNECTION=database`
   - The jobs table will be created automatically during migration

## How to Run

### Step 1: Start the Queue Worker (REQUIRED)

The queue worker processes CSV files in the background. **This must be running** for file processing to work.

Open a terminal and run:
```bash
php artisan queue:work
```

**Keep this terminal open** - the queue worker needs to run continuously.

### Step 2: Start the Development Server

Open a **second terminal** and run:
```bash
php artisan serve
```

The application will be available at: `http://localhost:8000`

### Step 3: Access the Application

Open your browser and navigate to:
```
http://localhost:8000
```

## Usage

### Uploading CSV Files

1. **Upload a file**:
   - Click "Upload File" button, or
   - Drag and drop a CSV file onto the upload area

2. **Watch the progress**:
   - Status will update in real-time: `pending` → `processing` → `completed`
   - Progress bar shows processing progress
   - Row count updates as rows are processed

3. **View upload history**:
   - All uploads are listed in the table below
   - Shows upload time, filename, and current status

### CSV File Format

Your CSV file must include these columns (case-insensitive, flexible matching):

- `UNIQUE_KEY` - Unique identifier for each product (used for UPSERT)
- `PRODUCT_TITLE` - Product title
- `PRODUCT_DESCRIPTION` - Product description
- `STYLE#` - Style number
- `SANMAR_MAINFRAME_COLOR` - Color information
- `SIZE` - Product size
- `COLOR_NAME` - Color name
- `PIECE_PRICE` - Price per piece

### Testing UPSERT Functionality

1. **Upload initial file** (`yoprint_test_import.csv`):
   - Wait for status to show "Completed"

2. **Check the data**:
   ```bash
   php artisan products:check
   ```
   Note some UNIQUE_KEY values and their PIECE_PRICE

3. **Upload updated file** (`yoprint_test_updated.csv`):
   - Wait for status to show "Completed"

4. **Verify updates**:
   ```bash
   # Check specific product
   php artisan products:check 62822
   ```
   - The `Updated` timestamp should be newer
   - The `PIECE_PRICE` should reflect changes from the updated file
   - The `Created` timestamp remains the same (proving it was updated, not recreated)

## Verification Commands

### Check All Products
```bash
php artisan products:check
```

### Check Specific Product
```bash
php artisan products:check {UNIQUE_KEY}
# Example:
php artisan products:check 62822
```

### Check Product Count
```bash
php artisan tinker --execute="echo 'Total products: ' . App\Models\Product::count();"
```

## API Endpoints

### Upload File
```
POST /csv-upload
Content-Type: multipart/form-data

Body:
- csv_file: (file)
```

### Get Upload Status
```
GET /api/csv-uploads/{id}/status
```

### Get Upload History
```
GET /api/csv-uploads
```

All API endpoints use `CsvUploadResource` transformer for consistent response format.

## Project Structure

```
app/
├── Console/Commands/
│   └── CheckProductData.php          # Command to verify product data
├── Http/
│   ├── Controllers/
│   │   └── CsvUploadController.php   # Main controller
│   └── Resources/
│       └── CsvUploadResource.php     # API transformer
├── Jobs/
│   └── ProcessCsvUploadJob.php       # Background job for CSV processing
└── Models/
    ├── CsvUpload.php                 # Upload tracking model
    └── Product.php                   # Product data model

database/
└── migrations/
    ├── create_csv_uploads_table.php  # Upload history table
    └── create_products_table.php     # Products table

resources/
└── views/
    └── csv-upload/
        └── index.blade.php           # Main upload interface
```

## Key Features Explained

### Idempotency
- Uploads are idempotent at the **product level** (not file level)
- Same `UNIQUE_KEY` = update existing product, not create duplicate
- You can upload the same file multiple times without creating duplicate products

### UPSERT
- Uses `Product::updateOrCreate(['unique_key' => $uniqueKey], $productData)`
- If `UNIQUE_KEY` exists → updates the record
- If `UNIQUE_KEY` doesn't exist → creates new record
- Perfect for updating prices or other fields in existing products

### Background Processing
- Files are processed asynchronously using Laravel queues
- Uses database queue driver (no Redis required)
- Status updates in real-time as processing progresses

### Real-time Updates
- Frontend polls status endpoint every 2 seconds
- Progress bars update automatically
- Row counts update in real-time

## Troubleshooting

### Files Not Processing
- **Make sure the queue worker is running**: `php artisan queue:work`
- Check the logs: `storage/logs/laravel.log`
- Check failed jobs: `php artisan queue:failed`

### Database Issues
- Ensure SQLite file exists: `database/database.sqlite`
- Run migrations: `php artisan migrate:fresh`

### CSV Upload Fails
- Check file size (max 50MB)
- Verify CSV has required columns
- Check logs for specific error messages

## Clearing Data for Fresh Start

To clear all data and start fresh:

```bash
# Clear database
php artisan migrate:fresh

# Clear uploaded files
# (Manually delete files in storage/app/csv-uploads/)

# Clear logs
# (Manually clear storage/logs/laravel.log)

# Clear queue
php artisan queue:clear

# Clear cache
php artisan cache:clear
```

## License

This project is part of the YoPrint coding assessment.

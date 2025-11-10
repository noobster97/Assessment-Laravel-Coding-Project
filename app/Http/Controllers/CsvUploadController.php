<?php

namespace App\Http\Controllers;

use App\Http\Resources\CsvUploadResource;
use App\Jobs\ProcessCsvUploadJob;
use App\Models\CsvUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CsvUploadController extends Controller
{
    /**
     * Display the upload form and history
     */
    public function index()
    {
        $uploads = CsvUpload::orderBy('created_at', 'desc')->get();
        return view('csv-upload.index', compact('uploads'));
    }

    /**
     * Handle file upload
     */
    public function store(Request $request)
    {
        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt|max:51200', // 50MB max
        ]);

        $file = $request->file('csv_file');
        
        // Calculate file hash for tracking
        // Note: Idempotency is handled at the product level via UNIQUE_KEY in the UPSERT logic
        // This allows users to upload updated files (even with same filename) and have records updated
        $fileHash = hash_file('sha256', $file->getRealPath());

        // Store file
        $filePath = $file->store('csv-uploads', 'local');
        $filename = $file->getClientOriginalName();

        // Create upload record
        $csvUpload = CsvUpload::create([
            'filename' => $filename,
            'file_path' => $filePath,
            'file_hash' => $fileHash,
            'status' => CsvUpload::STATUS_PENDING,
            'total_rows' => 0,
            'processed_rows' => 0,
        ]);

        // Dispatch job to process CSV in background
        ProcessCsvUploadJob::dispatch($csvUpload);

        return response()->json([
            'message' => 'File uploaded successfully. Processing started.',
            'upload' => new CsvUploadResource($csvUpload),
        ], 201);
    }

    /**
     * Get upload status (for polling)
     */
    public function status($id)
    {
        $upload = CsvUpload::findOrFail($id);
        
        return response()->json(new CsvUploadResource($upload));
    }

    /**
     * Get upload history
     */
    public function history()
    {
        $uploads = CsvUpload::orderBy('created_at', 'desc')->get();
        
        return response()->json(CsvUploadResource::collection($uploads));
    }
}

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>CSV File Upload</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            padding: 20px;
            background: #f5f5f5;
        }

        .container {
            max-width: 900px;
            margin: 0 auto;
            background: white;
            border: 2px solid #333;
            padding: 20px;
        }

        .upload-area {
            border: 2px solid #333;
            padding: 20px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #fff;
        }

        .upload-area.dragover {
            background: #f0f0f0;
            border-color: #4caf50;
        }

        .upload-text {
            color: #666;
            font-size: 14px;
        }

        .upload-btn {
            padding: 8px 20px;
            background: white;
            border: 2px solid #333;
            cursor: pointer;
            font-size: 14px;
            font-weight: bold;
        }

        .upload-btn:hover:not(:disabled) {
            background: #f0f0f0;
        }

        .upload-btn:disabled {
            background: #e0e0e0;
            cursor: not-allowed;
            opacity: 0.6;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            border: 2px solid #333;
        }

        th, td {
            border: 1px solid #333;
            padding: 12px;
            text-align: left;
        }

        th {
            background: #e0e0e0;
            font-weight: bold;
            font-size: 14px;
        }

        td {
            font-size: 13px;
        }

        .time-cell {
            width: 180px;
        }

        .filename-cell {
            width: 200px;
        }

        .status-cell {
            color: #333;
        }

        tbody tr:nth-child(even) {
            background: #f9f9f9;
        }

        tbody tr:hover {
            background: #f0f0f0;
        }

        .status-pending { color: #ff9800; font-weight: bold; }
        .status-processing { color: #2196f3; font-weight: bold; }
        .status-completed { color: #4caf50; font-weight: bold; }
        .status-failed { color: #f44336; font-weight: bold; }

        .progress-info {
            display: block;
            font-size: 11px;
            color: #999;
            margin-top: 4px;
            font-weight: normal;
        }

        .progress-bar {
            width: 100%;
            height: 6px;
            background: #e0e0e0;
            border: 1px solid #333;
            margin-top: 4px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            background: #4caf50;
            transition: width 0.3s ease;
        }

        .progress-fill.processing {
            background: #2196f3;
        }

        .progress-fill.pending {
            background: #ff9800;
        }

        input[type="file"] {
            display: none;
        }

        .time-ago {
            display: block;
            font-size: 11px;
            color: #999;
            margin-top: 2px;
        }

        .message {
            padding: 10px;
            margin-bottom: 10px;
            border: 2px solid #333;
            display: none;
        }

        .message.success {
            background: #d4edda;
            color: #155724;
        }

        .message.error {
            background: #f8d7da;
            color: #721c24;
        }

        .empty-state {
            text-align: center;
            padding: 40px;
            color: #999;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="upload-area" id="uploadArea">
            <span class="upload-text">Select file/Drag and drop</span>
            <button class="upload-btn" id="uploadBtn" onclick="document.getElementById('fileInput').click()">Upload File</button>
            <input type="file" id="fileInput" accept=".csv,.txt" onchange="handleFileSelect(this.files)">
        </div>

        <div class="message" id="message"></div>

        <table>
            <thead>
                <tr>
                    <th class="time-cell">Time ▲</th>
                    <th class="filename-cell">File Name ⇅</th>
                    <th class="status-cell">Status</th>
                </tr>
            </thead>
            <tbody id="fileTable">
                @if($uploads->isEmpty())
                    <tr>
                        <td colspan="3" class="empty-state">No uploads yet</td>
                    </tr>
                @else
                    @foreach($uploads as $upload)
                        <tr data-upload-id="{{ $upload->id }}">
                            <td class="time-cell">
                                {{ $upload->created_at->format('n-j-y g:ia') }}
                                <span class="time-ago">({{ $upload->created_at->diffForHumans() }})</span>
                            </td>
                            <td class="filename-cell">{{ $upload->filename }}</td>
                            <td class="status-cell status-{{ $upload->status }}">
                                {{ ucfirst($upload->status) }}
                                @if($upload->total_rows > 0)
                                    <span class="progress-info">{{ $upload->processed_rows }} / {{ $upload->total_rows }} rows</span>
                                    <div class="progress-bar">
                                        <div class="progress-fill {{ $upload->status }}" style="width: {{ ($upload->processed_rows / $upload->total_rows) * 100 }}%"></div>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                @endif
            </tbody>
        </table>
    </div>

    <script>
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        const uploadArea = document.getElementById('uploadArea');
        const fileInput = document.getElementById('fileInput');
        const uploadBtn = document.getElementById('uploadBtn');
        const message = document.getElementById('message');
        const fileTable = document.getElementById('fileTable');
        const pollingIntervals = {};

        function formatTime(date) {
            const month = date.getMonth() + 1;
            const day = date.getDate();
            const year = date.getFullYear() % 100;
            const hours = date.getHours();
            const minutes = String(date.getMinutes()).padStart(2, '0');
            const ampm = hours >= 12 ? 'pm' : 'am';
            const displayHours = hours > 12 ? hours - 12 : (hours === 0 ? 12 : hours);
            return `${month}-${day}-${year} ${displayHours}:${minutes}${ampm}`;
        }

        function timeAgo(date) {
            const seconds = Math.floor((new Date() - date) / 1000);
            if (seconds < 60) return '(just now)';
            const minutes = Math.floor(seconds / 60);
            if (minutes < 60) return `(${minutes} minute${minutes > 1 ? 's' : ''} ago)`;
            const hours = Math.floor(minutes / 60);
            if (hours < 24) return `(${hours} hour${hours > 1 ? 's' : ''} ago)`;
            const days = Math.floor(hours / 24);
            return `(${days} day${days > 1 ? 's' : ''} ago)`;
        }

        function addRowToTable(upload) {
            // Remove empty state row if exists
            const emptyRow = fileTable.querySelector('.empty-state');
            if (emptyRow) {
                emptyRow.parentElement.remove();
            }

            const row = fileTable.insertRow(0);
            row.setAttribute('data-upload-id', upload.id);
            
            const uploadDate = new Date(upload.created_at);
            
             const progressInfo = upload.total_rows > 0 
                 ? `<span class="progress-info">${upload.processed_rows} / ${upload.total_rows} rows</span>
                    <div class="progress-bar">
                        <div class="progress-fill ${upload.status}" style="width: ${(upload.processed_rows / upload.total_rows) * 100}%"></div>
                    </div>`
                 : '';
             
             row.innerHTML = `
                 <td class="time-cell">
                     ${formatTime(uploadDate)}
                     <span class="time-ago">${timeAgo(uploadDate)}</span>
                 </td>
                 <td class="filename-cell">${upload.filename}</td>
                 <td class="status-cell status-${upload.status}">
                     ${upload.status.charAt(0).toUpperCase() + upload.status.slice(1)}
                     ${progressInfo}
                 </td>
             `;

            // Start polling for this upload
            if (upload.status === 'pending' || upload.status === 'processing') {
                startPolling(upload.id);
            }
        }

         function updateRowStatus(uploadId, status, processedRows = null, totalRows = null) {
             const row = document.querySelector(`tr[data-upload-id="${uploadId}"]`);
             if (row) {
                 const statusCell = row.cells[2];
                 let statusText = status.charAt(0).toUpperCase() + status.slice(1);
                 
                 if (totalRows > 0 && processedRows !== null) {
                     const progressPercent = (processedRows / totalRows) * 100;
                     statusText += ` <span class="progress-info">${processedRows} / ${totalRows} rows</span>
                                    <div class="progress-bar">
                                        <div class="progress-fill ${status}" style="width: ${progressPercent}%"></div>
                                    </div>`;
                 }
                 
                 statusCell.innerHTML = statusText;
                 statusCell.className = `status-cell status-${status}`;
             }
         }

        function startPolling(uploadId) {
            if (pollingIntervals[uploadId]) {
                return; // Already polling
            }

            pollingIntervals[uploadId] = setInterval(async () => {
                try {
                     const response = await fetch(`/api/csv-uploads/${uploadId}/status`);
                     const data = await response.json();
                     
                     updateRowStatus(data.id, data.status, data.processed_rows, data.total_rows);

                    // Stop polling if completed or failed
                    if (data.status === 'completed' || data.status === 'failed') {
                        clearInterval(pollingIntervals[uploadId]);
                        delete pollingIntervals[uploadId];
                    }
                } catch (error) {
                    console.error('Error polling status:', error);
                    clearInterval(pollingIntervals[uploadId]);
                    delete pollingIntervals[uploadId];
                }
            }, 2000);
        }

        async function handleFileSelect(files) {
            if (files.length === 0) return;

            const file = files[0];
            const formData = new FormData();
            formData.append('csv_file', file);
            formData.append('_token', csrfToken);

            uploadBtn.disabled = true;
            uploadBtn.textContent = 'Uploading...';
            message.style.display = 'none';

            try {
                const response = await fetch('/csv-upload', {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                const data = await response.json();

                if (response.ok) {
                    message.className = 'message success';
                    message.textContent = data.message || 'File uploaded successfully';
                    message.style.display = 'block';

                    // Add new row to table
                    if (data.upload) {
                        addRowToTable(data.upload);
                    }

                    // Reset file input
                    fileInput.value = '';
                } else {
                    message.className = 'message error';
                    message.textContent = data.message || 'Upload failed';
                    message.style.display = 'block';
                }
            } catch (error) {
                message.className = 'message error';
                message.textContent = 'Error: ' + error.message;
                message.style.display = 'block';
            } finally {
                uploadBtn.disabled = false;
                uploadBtn.textContent = 'Upload File';
            }
        }

        // Drag and drop functionality
        uploadArea.addEventListener('dragover', (e) => {
            e.preventDefault();
            uploadArea.classList.add('dragover');
        });

        uploadArea.addEventListener('dragleave', () => {
            uploadArea.classList.remove('dragover');
        });

        uploadArea.addEventListener('drop', (e) => {
            e.preventDefault();
            uploadArea.classList.remove('dragover');
            if (e.dataTransfer.files.length > 0) {
                fileInput.files = e.dataTransfer.files;
                handleFileSelect(e.dataTransfer.files);
            }
        });

        // Initialize polling for existing uploads
        document.addEventListener('DOMContentLoaded', function() {
            const existingRows = fileTable.querySelectorAll('tr[data-upload-id]');
            existingRows.forEach(row => {
                const uploadId = row.getAttribute('data-upload-id');
                const statusCell = row.cells[2];
                const status = statusCell.textContent.toLowerCase().trim();
                
                if (status === 'pending' || status === 'processing') {
                    startPolling(uploadId);
                }
            });
        });
    </script>
</body>
</html>

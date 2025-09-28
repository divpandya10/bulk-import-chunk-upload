<!-- resources/views/bulk-import.blade.php -->
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Bulk Import System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .drop-zone {
            border: 2px dashed #ccc;
            border-radius: 10px;
            padding: 40px;
            text-align: center;
            transition: all 0.3s ease;
            cursor: pointer;
        }
        .drop-zone.dragover {
            border-color: #007bff;
            background-color: #f8f9fa;
        }
        .upload-item {
            border: 1px solid #dee2e6;
            border-radius: 5px;
            padding: 15px;
            margin-bottom: 10px;
        }
        .upload-item.completed {
            background-color: #d4edda;
            border-color: #c3e6cb;
        }
        .upload-item.error {
            background-color: #f8d7da;
            border-color: #f5c6cb;
        }
    </style>
</head>

<body>
    <div class="container mt-5">
        <h1>Bulk Import System</h1>

        <!-- CSV Import Section -->
        <div class="card mt-4">
            <div class="card-header">
                <h3>CSV Import</h3>
            </div>
            <div class="card-body">
                <form id="csvForm" enctype="multipart/form-data">
                    <div class="mb-3">
                        <input type="file" class="form-control" id="csvFile" accept=".csv" required>
                    </div>
                    <button type="submit" class="btn btn-primary">Import CSV</button>
                    <button type="button" class="btn btn-secondary" onclick="generateMockCsv()">Generate Mock CSV</button>
                </form>
                <div id="csvResults" class="mt-3"></div>
            </div>
        </div>

        <!-- Image Upload Section -->
        <div class="card mt-4">
            <div class="card-header">
                <h3>Chunked Image Upload</h3>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <input type="text" class="form-control mb-2" id="productSku" placeholder="Product SKU (optional)">
                </div>
                
                <!-- Drag and Drop Zone -->
                <div id="dropZone" class="drop-zone">
                    <i class="fas fa-cloud-upload-alt fa-3x text-muted mb-3"></i>
                    <h4>Drag & Drop Images Here</h4>
                    <p class="text-muted">or click to select files</p>
                    <input type="file" id="fileInput" multiple accept="image/*" style="display: none;">
                </div>

                <!-- Upload Progress -->
                <div id="uploadProgress" class="mt-3" style="display: none;">
                    <h5>Upload Progress</h5>
                    <div id="uploadItems"></div>
                </div>

                <!-- Results -->
                <div id="uploadResults" class="mt-3"></div>
            </div>
        </div>

        <!-- Statistics Section -->
        <div class="card mt-4">
            <div class="card-header">
                <h3>Statistics</h3>
            </div>
            <div class="card-body">
                <button class="btn btn-info" onclick="loadStats()">Refresh Statistics</button>
                <div id="statsResults" class="mt-3"></div>
            </div>
        </div>
    </div>

    <script>
        // CSRF token setup
        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        
        // Global variables
        let activeUploads = new Map();
        let uploadCounter = 0;

        // CSV Import functionality
        document.getElementById('csvForm').addEventListener('submit', async function (e) {
            e.preventDefault();

            const fileInput = document.getElementById('csvFile');
            const file = fileInput.files[0];

            if (!file) {
                alert('Please select a CSV file');
                return;
            }

            const formData = new FormData();
            formData.append('csv_file', file);

            try {
                const response = await fetch('/api/bulk-import/import-csv', {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-CSRF-TOKEN': csrfToken
                    }
                });

                const result = await response.json();
                displayCsvResults(result);

            } catch (error) {
                console.error('Error:', error);
                document.getElementById('csvResults').innerHTML = `<div class="alert alert-danger">Error: ${error.message}</div>`;
            }
        });

        function displayCsvResults(result) {
            const resultsDiv = document.getElementById('csvResults');

            if (result.success) {
                const summary = result.summary;
                resultsDiv.innerHTML = `
                    <div class="alert alert-success">
                        <h5>Import Complete!</h5>
                        <p><strong>Total:</strong> ${summary.total}</p>
                        <p><strong>Imported:</strong> ${summary.imported}</p>
                        <p><strong>Updated:</strong> ${summary.updated}</p>
                        <p><strong>Invalid:</strong> ${summary.invalid}</p>
                        <p><strong>Duplicates:</strong> ${summary.duplicates}</p>
                        ${summary.errors.length > 0 ? `<p><strong>Errors:</strong><br>${summary.errors.map(e => `Row ${e.row}: ${e.reason}`).join('<br>')}</p>` : ''}
                    </div>
                `;
            } else {
                resultsDiv.innerHTML = `<div class="alert alert-danger">Error: ${result.error}</div>`;
            }
        }

        async function generateMockCsv() {
            try {
                // Generate mock CSV data
                const csvData = generateMockCsvData(10000);
                const blob = new Blob([csvData], { type: 'text/csv' });
                const url = window.URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = 'mock_products.csv';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);
                window.URL.revokeObjectURL(url);
            } catch (error) {
                console.error('Error:', error);
                alert('Error generating mock CSV');
            }
        }

        function generateMockCsvData(rowCount) {
            const headers = 'sku,name,price,image\n';
            let csv = headers;
            
            for (let i = 1; i <= rowCount; i++) {
                const sku = `SKU-${String(i).padStart(6, '0')}`;
                const name = `Product ${i}`;
                const price = (Math.random() * 1000 + 10).toFixed(2);
                const image = `image_${i}.jpg`;
                csv += `${sku},"${name}",${price},${image}\n`;
            }
            
            return csv;
        }

        // Drag and Drop functionality
        const dropZone = document.getElementById('dropZone');
        const fileInput = document.getElementById('fileInput');

        dropZone.addEventListener('click', () => fileInput.click());
        dropZone.addEventListener('dragover', handleDragOver);
        dropZone.addEventListener('dragleave', handleDragLeave);
        dropZone.addEventListener('drop', handleDrop);
        fileInput.addEventListener('change', handleFileSelect);

        function handleDragOver(e) {
            e.preventDefault();
            dropZone.classList.add('dragover');
        }

        function handleDragLeave(e) {
            e.preventDefault();
            dropZone.classList.remove('dragover');
        }

        function handleDrop(e) {
            e.preventDefault();
            dropZone.classList.remove('dragover');
            const files = Array.from(e.dataTransfer.files);
            handleFiles(files);
        }

        function handleFileSelect(e) {
            const files = Array.from(e.target.files);
            handleFiles(files);
        }

        function handleFiles(files) {
            const imageFiles = files.filter(file => file.type.startsWith('image/'));
            
            if (imageFiles.length === 0) {
                alert('Please select image files only');
                return;
            }

            showUploadProgress();
            imageFiles.forEach(file => uploadFile(file));
        }

        function showUploadProgress() {
            document.getElementById('uploadProgress').style.display = 'block';
            document.getElementById('uploadItems').innerHTML = '';
        }

        async function uploadFile(file) {
            const uploadId = ++uploadCounter;
            const identifier = `upload_${Date.now()}_${uploadId}`;
            
            // Create upload item
            const uploadItem = createUploadItem(uploadId, file.name);
            activeUploads.set(uploadId, { file, identifier, uploadItem });

            try {
                // Calculate file hash for checksum
                const checksum = await calculateFileHash(file);
                
                // Upload in chunks
                const chunkSize = 1024 * 1024; // 1MB chunks
                const totalChunks = Math.ceil(file.size / chunkSize);
                
                for (let chunkNumber = 1; chunkNumber <= totalChunks; chunkNumber++) {
                    const start = (chunkNumber - 1) * chunkSize;
                    const end = Math.min(start + chunkSize, file.size);
                    const chunk = file.slice(start, end);
                    
                    const formData = new FormData();
                    formData.append('identifier', identifier);
                    formData.append('chunk_number', chunkNumber);
                    formData.append('total_chunks', totalChunks);
                    formData.append('chunk', chunk);
                    formData.append('filename', file.name);
                    formData.append('total_size', file.size);
                    formData.append('checksum', checksum);

                    const response = await fetch('/api/upload/chunk', {
                        method: 'POST',
                        body: formData,
                        headers: {
                            'X-CSRF-TOKEN': csrfToken
                        }
                    });

                    const result = await response.json();
                    
                    if (!result.success) {
                        throw new Error(result.error);
                    }

                    // Update progress
                    const progress = Math.round((chunkNumber / totalChunks) * 100);
                    updateUploadProgress(uploadId, progress, result.message);

                    if (result.completed) {
                        // Process the completed upload
                        await processUpload(identifier, uploadId);
                        break;
                    }
                }
            } catch (error) {
                console.error('Upload error:', error);
                updateUploadError(uploadId, error.message);
            }
        }

        async function calculateFileHash(file) {
            const buffer = await file.arrayBuffer();
            const hashBuffer = await crypto.subtle.digest('SHA-256', buffer);
            const hashArray = Array.from(new Uint8Array(hashBuffer));
            return hashArray.map(b => b.toString(16).padStart(2, '0')).join('');
        }

        function createUploadItem(uploadId, filename) {
            const uploadItems = document.getElementById('uploadItems');
            const item = document.createElement('div');
            item.className = 'upload-item';
            item.id = `upload-${uploadId}`;
            item.innerHTML = `
                <div class="d-flex justify-content-between align-items-center">
                    <span><strong>${filename}</strong></span>
                    <span class="badge bg-secondary">0%</span>
                </div>
                <div class="progress mt-2">
                    <div class="progress-bar" role="progressbar" style="width: 0%"></div>
                </div>
                <div class="upload-status mt-2"></div>
            `;
            uploadItems.appendChild(item);
            return item;
        }

        function updateUploadProgress(uploadId, progress, message) {
            const upload = activeUploads.get(uploadId);
            if (!upload) return;

            const progressBar = upload.uploadItem.querySelector('.progress-bar');
            const badge = upload.uploadItem.querySelector('.badge');
            const status = upload.uploadItem.querySelector('.upload-status');

            progressBar.style.width = `${progress}%`;
            badge.textContent = `${progress}%`;
            status.textContent = message;
        }

        function updateUploadError(uploadId, error) {
            const upload = activeUploads.get(uploadId);
            if (!upload) return;

            upload.uploadItem.classList.add('error');
            upload.uploadItem.querySelector('.upload-status').innerHTML = `<span class="text-danger">Error: ${error}</span>`;
        }

        function updateUploadCompleted(uploadId, variants) {
            const upload = activeUploads.get(uploadId);
            if (!upload) return;

            upload.uploadItem.classList.add('completed');
            upload.uploadItem.querySelector('.upload-status').innerHTML = `
                <span class="text-success">Completed! Generated ${variants.length} variants</span>
            `;
        }

        async function processUpload(identifier, uploadId) {
            try {
                const productSku = document.getElementById('productSku').value;
                
                const response = await fetch('/api/upload/process', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        identifier: identifier,
                        imageable_type: 'App\\Models\\Product',
                        imageable_id: 1 // Default product ID, in real app this would be dynamic
                    })
                });

                const result = await response.json();
                
                if (result.success) {
                    updateUploadCompleted(uploadId, result.variants);
                } else {
                    updateUploadError(uploadId, result.error);
                }
            } catch (error) {
                console.error('Processing error:', error);
                updateUploadError(uploadId, error.message);
            }
        }

        // Statistics functionality
        async function loadStats() {
            try {
                const response = await fetch('/api/bulk-import/stats', {
                    headers: {
                        'X-CSRF-TOKEN': csrfToken
                    }
                });

                const result = await response.json();
                displayStats(result);
            } catch (error) {
                console.error('Error loading stats:', error);
                document.getElementById('statsResults').innerHTML = 
                    `<div class="alert alert-danger">Error loading statistics: ${error.message}</div>`;
            }
        }

        function displayStats(result) {
            const statsDiv = document.getElementById('statsResults');

            if (result.success) {
                const stats = result.stats;
                statsDiv.innerHTML = `
                    <div class="row">
                        <div class="col-md-6">
                            <h5>Products</h5>
                            <p><strong>Total Products:</strong> ${stats.total_products}</p>
                            <p><strong>Products with Images:</strong> ${stats.products_with_images}</p>
                        </div>
                        <div class="col-md-6">
                            <h5>Images & Uploads</h5>
                            <p><strong>Total Images:</strong> ${stats.total_images}</p>
                            <p><strong>Total Uploads:</strong> ${stats.total_uploads}</p>
                            <p><strong>Completed Uploads:</strong> ${stats.completed_uploads}</p>
                        </div>
                    </div>
                    ${stats.images_by_variant ? `
                        <div class="mt-3">
                            <h5>Images by Variant</h5>
                            <ul>
                                ${Object.entries(stats.images_by_variant).map(([variant, count]) => 
                                    `<li><strong>${variant}:</strong> ${count}</li>`
                                ).join('')}
                            </ul>
                        </div>
                    ` : ''}
                `;
            } else {
                statsDiv.innerHTML = `<div class="alert alert-danger">Error: ${result.error}</div>`;
            }
        }

        // Load stats on page load
        document.addEventListener('DOMContentLoaded', loadStats);
    </script>
</body>

</html>
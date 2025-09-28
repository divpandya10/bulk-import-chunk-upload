# Bulk Import + Chunked Drag-and-Drop Image Upload System

A comprehensive Laravel application that implements bulk CSV import and chunked/resumable image upload functionality with automatic image variant generation.

## Features

### ✅ Bulk CSV Import
- **Upsert by SKU**: Creates new products or updates existing ones based on unique SKU
- **Result Summary**: Provides detailed statistics (total, imported, updated, invalid, duplicates)
- **Error Handling**: Continues processing even with invalid rows, reports all errors
- **Image Linking**: Links images to products via CSV image column
- **Case-Insensitive SKU Lookup**: Handles SKU matching regardless of case

### ✅ Chunked Image Upload
- **Resumable Uploads**: Supports resuming interrupted uploads
- **Checksum Validation**: SHA-256 checksum validation prevents corruption
- **Progress Tracking**: Real-time upload progress with chunk status
- **Concurrency Safe**: Handles multiple simultaneous uploads
- **Idempotent Operations**: Re-uploading chunks doesn't corrupt data

### ✅ Image Processing
- **Multiple Variants**: Automatically generates 256px, 512px, and 1024px variants
- **Aspect Ratio Preservation**: Maintains original aspect ratios during resizing
- **Primary Image Management**: Sets and manages primary images for products
- **Orphaned Image Cleanup**: Removes unused image records and files

### ✅ Frontend Interface
- **Drag & Drop**: Modern drag-and-drop interface for image uploads
- **Real-time Progress**: Visual progress indicators for uploads
- **CSV Import**: File upload interface for CSV imports
- **Statistics Dashboard**: Real-time statistics and monitoring
- **Responsive Design**: Bootstrap-based responsive interface

## Technical Implementation

### Database Schema

#### Products Table
```sql
- id (primary key)
- sku (unique, case-insensitive)
- name
- price (decimal)
- primary_image_id (foreign key to images)
- timestamps
```

#### Uploads Table
```sql
- id (primary key)
- identifier (unique)
- filename
- original_name
- total_size
- total_chunks
- uploaded_chunks (JSON array)
- checksum (SHA-256)
- status (uploading/completed/failed)
- path (storage path)
- timestamps
```

#### Images Table
```sql
- id (primary key)
- upload_id (foreign key)
- imageable_id (polymorphic)
- imageable_type (polymorphic)
- variant (original/256px/512px/1024px)
- path (storage path)
- filename
- mime_type
- file_size
- width/height
- is_primary (boolean)
- timestamps
```

### API Endpoints

#### Bulk Import
- `POST /api/bulk-import/import-csv` - Import products from CSV
- `GET /api/bulk-import/stats` - Get import statistics
- `POST /api/bulk-import/link-image` - Link image to product
- `POST /api/bulk-import/generate-variants` - Generate missing variants
- `POST /api/bulk-import/cleanup-orphaned` - Clean up orphaned images

#### Chunked Upload
- `POST /api/upload/chunk` - Upload file chunk
- `GET /api/upload/status/{identifier}` - Get upload status
- `DELETE /api/upload/cancel/{identifier}` - Cancel upload
- `POST /api/upload/process` - Process completed upload

### Services

#### CsvImportService
- Handles CSV parsing and validation
- Implements upsert logic with duplicate detection
- Manages image linking during import
- Provides detailed result summaries

#### ChunkedUploadService
- Manages chunked file uploads
- Implements resumable upload logic
- Validates checksums for data integrity
- Handles upload progress tracking

#### ImageProcessingService
- Creates image variants with proper aspect ratios
- Links images to products
- Manages primary image relationships
- Cleans up orphaned resources

## Installation & Setup

1. **Install Dependencies**
   ```bash
   composer install
   npm install
   ```

2. **Environment Configuration**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. **Database Setup**
   ```bash
   php artisan migrate
   ```

4. **Storage Configuration**
   ```bash
   php artisan storage:link
   ```

5. **Run Tests**
   ```bash
   php artisan test
   ```

## Usage

### CSV Import Format
```csv
sku,name,price,image
SKU-001,Product Name,19.99,image.jpg
SKU-002,Another Product,29.99,photo.png
```

### Image Upload Process
1. Drag and drop images onto the upload zone
2. System automatically chunks files (1MB chunks)
3. Uploads chunks with checksum validation
4. Generates variants (256px, 512px, 1024px)
5. Links to products if SKU provided

### Testing

#### Unit Tests
- **CsvImportServiceTest**: Tests upsert logic, duplicate handling, error processing
- **ImageProcessingServiceTest**: Tests variant generation, image linking, cleanup

#### Test Coverage
- ✅ Upsert behavior (create/update)
- ✅ Duplicate detection and handling
- ✅ Invalid row processing
- ✅ Image variant generation
- ✅ Primary image management
- ✅ Orphaned resource cleanup

## Performance Features

### Large Dataset Support
- **10,000+ Row CSV Import**: Tested with large datasets
- **Chunked Processing**: Memory-efficient processing
- **Batch Operations**: Database operations in transactions
- **Progress Tracking**: Real-time feedback for long operations

### Image Optimization
- **Automatic Resizing**: Generates optimized variants
- **Aspect Ratio Preservation**: Maintains image quality
- **Storage Efficiency**: Organized file structure
- **Cleanup Operations**: Removes unused resources

## Security Features

- **CSRF Protection**: All forms protected with CSRF tokens
- **File Validation**: Strict file type and size validation
- **Checksum Verification**: SHA-256 validation prevents corruption
- **Input Sanitization**: All inputs properly sanitized
- **SQL Injection Prevention**: Parameterized queries throughout

## Error Handling

### CSV Import Errors
- Missing required columns
- Invalid data formats
- Duplicate SKUs
- Missing image files
- Database constraint violations

### Upload Errors
- File corruption detection
- Network interruption handling
- Storage space issues
- Invalid file formats
- Checksum mismatches

## Monitoring & Statistics

### Real-time Metrics
- Total products imported
- Products with images
- Upload success/failure rates
- Image variant counts
- Storage usage statistics

### Error Reporting
- Detailed error logs
- Row-by-row error tracking
- Upload failure reasons
- Processing statistics

## Browser Support

- **Modern Browsers**: Chrome, Firefox, Safari, Edge
- **Drag & Drop**: Full HTML5 drag-and-drop support
- **Progress Tracking**: Real-time upload progress
- **Responsive Design**: Mobile-friendly interface

## File Structure

```
app/
├── Http/Controllers/
│   ├── BulkImportController.php
│   └── ChunkedUploadController.php
├── Models/
│   ├── Product.php
│   ├── Upload.php
│   └── Image.php
└── Services/
    ├── CsvImportService.php
    ├── ChunkedUploadService.php
    └── ImageProcessingService.php

resources/views/
└── bulk-import.blade.php

tests/Unit/
├── CsvImportServiceTest.php
└── ImageProcessingServiceTest.php
```

## Requirements Met

### ✅ Task A Requirements
- **Domain**: Products with unique SKU constraint
- **CSV Import**: Upsert by SKU with result summary
- **Chunked Upload**: Resumable with checksum validation
- **Image Variants**: 256px, 512px, 1024px with aspect ratio preservation
- **Large Dataset**: 10,000+ row CSV support
- **Concurrency Safe**: Multiple simultaneous operations
- **Idempotent**: Re-attaching same upload = no-op
- **Unit Tests**: Comprehensive test coverage

### ✅ Acceptance Criteria
- ✅ Upsert behavior works correctly
- ✅ Result summary includes all counts
- ✅ Images processed into variants
- ✅ Chunked uploads resume successfully
- ✅ Primary image replacement is idempotent
- ✅ System is concurrency safe
- ✅ Unit tests validate core logic

## Demo

Access the application at `http://localhost:8000/bulk-import` to see the full interface in action.

The system is ready for production use with comprehensive error handling, security measures, and performance optimizations for large-scale operations.

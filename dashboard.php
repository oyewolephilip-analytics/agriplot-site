<?php
// Core System Error Diagnostics Pipeline Activation
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
session_start();

// Route Protection check
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

require_once 'db.php';

$upload_message = "";
$message_type = "";
$current_user_id = $_SESSION['user_id'];

// --- BACKEND FILE UPLOAD HANDLING ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['manifest_file'])) {
    $file = $_FILES['manifest_file'];
    
    // Set up standard target folder directory inside htdocs
    $target_dir = "uploads/";
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0777, true); // Create directory safely if missing
    }
    
    $filename = basename($file["name"]);
    // Clean up filename spaces to prevent system routing breaks
    $clean_filename = time() . '_' . preg_replace("/\s+/", "_", $filename);
    $target_file_path = $target_dir . $clean_filename;
    $file_type = strtolower(pathinfo($target_file_path, PATHINFO_EXTENSION));
    
    // Strict extension type verification filtering rules
    $allowed_types = array("csv", "xlsx", "txt", "pdf");
    
    if (empty($filename)) {
        $upload_message = "Please select a valid file first.";
        $message_type = "error";
    } elseif (!in_array($file_type, $allowed_types)) {
        $upload_message = "Rejected. Only CSV, XLSX, TXT, and PDF records are accepted.";
        $message_type = "error";
    } elseif ($file["size"] > 5000000) { // Limit size to 5MB
        $upload_message = "File is too large. Max allowed size limit is 5MB.";
        $message_type = "error";
    } else {
        // Move the file out of temp storage into your permanent upload directory
        if (move_uploaded_file($file["tmp_name"], $target_file_path)) {
            try {
                // Start a database transaction to ensure either everything saves or nothing saves
                $pdo->beginTransaction();

                // 1. Log the main manifest file entry
                $stmt = $pdo->prepare("INSERT INTO manifests (user_id, filename) VALUES (:user_id, :filename)");
                $stmt->execute([
                    'user_id' => $current_user_id,
                    'filename' => $filename
                ]);
                
                // Get the ID of the manifest we just inserted
                $new_manifest_id = $pdo->lastInsertId();

                // 2. Open the file and parse its rows if it's a CSV file
                if ($file_type === 'csv') {
                    if (($handle = fopen($target_file_path, "r")) !== FALSE) {
                        // Skip the first row (the column headers like Asset_ID, Supplier_Name)
                        fgetcsv($handle, 1000, ",");

                        // Prepare the secure insertion statement for individual records
                        $insert_record_sql = "INSERT INTO harvest_records 
                            (user_id, manifest_id, asset_id, supplier_name, commodity_type, harvest_weight_kg, gps_coordinates, risk_status) 
                            VALUES (:user_id, :manifest_id, :asset_id, :supplier_name, :commodity_type, :harvest_weight_kg, :gps_coordinates, :risk_status)";
                        
                        $record_stmt = $pdo->prepare($insert_record_sql);

                        // Loop through each row of data in the spreadsheet one line at a time
                        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                            // Ensure the row has the expected number of columns before trying to read it
                            if (count($data) >= 6) {
                                $record_stmt->execute([
                                    'user_id'             => $current_user_id,
                                    'manifest_id'         => $new_manifest_id,
                                    'asset_id'            => trim($data[0]),
                                    'supplier_name'       => trim($data[1]),
                                    'commodity_type'      => trim($data[2]),
                                    'harvest_weight_kg'   => (int)trim($data[3]),
                                    'gps_coordinates'     => trim($data[4]),
                                    'risk_status'         => trim($data[5])
                                ]);
                            }
                        }
                        fclose($handle);
                    }
                }

                // If everything executed correctly, commit the changes to the database
                $pdo->commit();
                
                $upload_message = "Success! Manifest logged and all data rows parsed into the system.";
                $message_type = "success";
            } catch (PDOException $e) {
                // If any error occurred during parsing, roll back the transaction entirely
                $pdo->rollBack();
                $upload_message = "Processing failed: " . $e->getMessage();
                $message_type = "error";
            }
        } else {
            $upload_message = "Internal server error moving file.";
            $message_type = "error";
        }
    }
}

// --- FETCH LOGGED-IN USER RECORD SETS GLOBAL PIPELINE ---
try {
    $stmt = $pdo->prepare("SELECT * FROM manifests WHERE user_id = :user_id ORDER BY uploaded_at DESC");
    $stmt->execute(['user_id' => $current_user_id]);
    $user_manifests = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $user_manifests = array();
}

try {
    $stmt = $pdo->prepare("SELECT * FROM harvest_records WHERE user_id = :user_id ORDER BY created_at DESC LIMIT 10");
    $stmt->execute(['user_id' => $current_user_id]);
    $parsed_harvest_records = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $parsed_harvest_records = array();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agriplot - System Dashboard</title>
    <link href="https://googleapis.com" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Inter', sans-serif; }
        body { background-color: #0b0a0f; color: #ffffff; min-height: 100vh; padding: 40px; }
        .dashboard-container { max-width: 1200px; margin: 0 auto; }
        
        /* Layout Layout Headers */
        .dashboard-header { display: flex; justify-content: space-between; align-items: center; padding-bottom: 30px; border-bottom: 1px solid rgba(255, 255, 255, 0.08); margin-bottom: 30px; }
        .user-info h1 { font-size: 1.8rem; font-weight: 600; margin-bottom: 6px; letter-spacing: -0.02em; }
        .user-info p { color: #9aa0ac; font-size: 0.9rem; }
        .user-info strong { color: #38bdf8; font-weight: 500; }
        .logout-btn { background: rgba(232, 115, 74, 0.1); color: #e8734a; border: 1px solid rgba(232, 115, 74, 0.2); padding: 10px 20px; border-radius: 100px; text-decoration: none; font-size: 0.85rem; font-weight: 500; transition: all 0.2s ease; }
        .logout-btn:hover { background: #e8734a; color: #ffffff; }

        /* Notification Elements */
        .alert { padding: 14px 20px; border-radius: 12px; margin-bottom: 30px; font-size: 0.9rem; border: 1px solid; }
        .alert-success { background: rgba(47, 158, 92, 0.08); color: #b5e49f; border-color: rgba(47, 158, 92, 0.2); }
        .alert-error { background: rgba(232, 115, 74, 0.08); color: #e8734a; border-color: rgba(232, 115, 74, 0.2); }

        /* 3-Column Metrics System */
        .metrics-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .metric-card { background: rgba(255, 255, 255, 0.02); border: 1px solid rgba(255, 255, 255, 0.05); padding: 24px; border-radius: 18px; }
        .metric-card h3 { font-size: 0.85rem; color: #9aa0ac; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 12px; font-weight: 500; }
        .metric-val { font-size: 2.2rem; font-weight: 700; margin-bottom: 6px; letter-spacing: -0.02em; }
        .metric-card--green .metric-val { color: #b5e49f; }
        .metric-card--blue .metric-val { color: #38bdf8; }
        .metric-card--orange .metric-val { color: #e8734a; }
        .metric-desc { font-size: 0.8rem; color: rgba(255, 255, 255, 0.35); }

        /* Two Column Panel Grid Blocks */
        .workspace-layout { display: grid; grid-template-columns: 2fr 1fr; gap: 20px; }
        .panel { background: rgba(255, 255, 255, 0.02); border: 1px solid rgba(255, 255, 255, 0.05); border-radius: 20px; padding: 30px; }
        .panel-title { font-size: 1.1rem; font-weight: 600; margin-bottom: 20px; color: #ffffff; }

        /* Interactive File Upload Area Form Components */
        .upload-section { margin-bottom: 30px; background: rgba(255, 255, 255, 0.01); border: 1px dashed rgba(255, 255, 255, 0.1); border-radius: 14px; padding: 24px; text-align: center; }
        .file-input-wrapper { margin-bottom: 14px; }
        .file-input-wrapper input[type="file"] { color: #9aa0ac; font-size: 0.85rem; }
        .btn-upload { background: #38bdf8; color: #0b0a0f; font-weight: 600; font-size: 0.85rem; padding: 10px 20px; border-radius: 50px; cursor: pointer; border: none; transition: background 0.2s ease; }
        .btn-upload:hover { background: #7dd3fc; }

        /* Live Database Data Tables Components */
        .data-table-container { width: 100%; overflow-x: auto; }
        .data-table { width: 100%; border-collapse: collapse; text-align: left; font-size: 0.9rem; }
        .data-table th { color: #9aa0ac; font-weight: 500; padding: 12px 16px; border-bottom: 1px solid rgba(255, 255, 255, 0.08); font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.05em; }
		        .data-table td { padding: 14px 16px; border-bottom: 1px solid rgba(255, 255, 255, 0.04); color: #cfcfcf; }
        .data-table tr:hover td { background: rgba(255, 255, 255, 0.01); }
        .status-badge { display: inline-block; padding: 4px 10px; border-radius: 50px; font-size: 0.75rem; font-weight: 500; background: rgba(56, 189, 248, 0.1); color: #38bdf8; }

        /* Secondary Actions Control Links */
        .action-list { display: flex; flex-direction: column; gap: 16px; }
        .action-card { background: rgba(255, 255, 255, 0.02); border: 1px solid rgba(255, 255, 255, 0.05); padding: 16px; border-radius: 12px; cursor: not-allowed; text-align: left; width: 100%; color: inherit; opacity: 0.6; }
        .action-card h4 { font-size: 0.95rem; font-weight: 600; margin-bottom: 4px; color: rgba(255, 255, 255, 0.75); }
        .action-card p { font-size: 0.8rem; color: #6b7488; line-height: 1.4; }

        @media (max-width: 900px) {
            body { padding: 20px; }
            .workspace-layout { grid-template-columns: 1fr; }
            .dashboard-header { flex-direction: column; align-items: flex-start; gap: 20px; }
        }
    </style>
</head>
<body>

    <div class="dashboard-container">
        
        <!-- Header Section -->
        <div class="dashboard-header">
            <div class="user-info">
                <h1>System Dashboard</h1>
                <p>Authenticated as: <strong><?php echo htmlspecialchars($_SESSION['user_email']); ?></strong></p>
            </div>
            <a href="logout.php" class="logout-btn">Log Out</a>
        </div>

        <!-- Render Success/Error Notification Messages Natively -->
        <?php if (!empty($upload_message)): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <?php echo htmlspecialchars($upload_message); ?>
            </div>
        <?php endif; ?>

        <!-- Stat Cards -->
        <div class="metrics-grid">
            <div class="metric-card metric-card--green">
                <h3>Planted Area</h3>
                <div class="metric-val">81M+</div>
                <div class="metric-desc">Hectares globally monitored</div>
            </div>
            <div class="metric-card metric-card--blue">
                <h3>Active Facilities</h3>
                <div class="metric-val">17.6K+</div>
                <div class="metric-desc">Processing units registered</div>
            </div>
            <div class="metric-card metric-card--orange">
                <h3>Traceability Units</h3>
                <div class="metric-val">1.8K+</div>
                <div class="metric-desc">Linked directly to plantation source</div>
            </div>
        </div>

        <!-- Dynamic Content Columns -->
        <div class="workspace-layout">
            
            <!-- Left Grid Pane: Live Database Operations Table -->
            <div class="panel">
                <div class="panel-title">Supply Chain Data Manifests</div>
                
                <form action="dashboard.php" method="POST" enctype="multipart/form-data" class="upload-section">
                    <div class="file-input-wrapper">
                        <input type="file" name="manifest_file" required>
                    </div>
                    <button type="submit" class="btn-upload">Upload Manifest Spreadsheet</button>
                </form>

                <div class="data-table-container">
                    <?php if (count($user_manifests) > 0): ?>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>File Name</th>
                                    <th>Upload Timestamp</th>
                                    <th>Audit Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($user_manifests as $manifest): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($manifest['filename']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($manifest['uploaded_at']); ?></td>
                                        <td><span class="status-badge"><?php echo htmlspecialchars($manifest['file_status']); ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div style="text-align: center; color: #6b7488; padding: 20px; font-size: 0.9rem;">
                            No data sheets logged. Choose a compliance spreadsheet record above to start processing tracks.
                        </div>
                    <?php endif; ?>
                </div>

                <div class="panel-title" style="margin-top: 40px; border-top: 1px solid rgba(255,255,255,0.08); padding-top: 30px;">
                    Parsed EUDR Farm Geolocations
                </div>
                
                <div class="data-table-container">
                    <?php if (count($parsed_harvest_records) > 0): ?>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Asset ID</th>
                                    <th>Supplier Name</th>
                                    <th>Commodity</th>
                                    <th>Weight (KG)</th>
                                    <th>GPS Coordinates</th>
                                    <th>EUDR Risk</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($parsed_harvest_records as $record): ?>
                                    <tr>
                                        <td><code style="color: #38bdf8; background: rgba(56,189,248,0.05); padding: 2px 6px; border-radius: 4px; font-size: 0.8rem;"><?php echo htmlspecialchars($record['asset_id']); ?></code></td>
                                        <td><strong><?php echo htmlspecialchars($record['supplier_name']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($record['commodity_type']); ?></td>
                                        <td><?php echo number_format($record['harvest_weight_kg']); ?> kg</td>
                                        <td style="font-family: monospace; font-size: 0.85rem; color: #a3b899;"><?php echo htmlspecialchars($record['gps_coordinates']); ?></td>
                                        <td>
                                            <?php 
                                                $status = strtolower($record['risk_status']);
                                                $badge_color = '#38bdf8'; 
                                                $badge_bg = 'rgba(56, 189, 248, 0.1)';
                                                
                                                if (strpos($status, 'low') !== false || strpos($status, 'compliant') !== false) {
                                                    $badge_color = '#b5e49f'; 
                                                    $badge_bg = 'rgba(181, 228, 159, 0.1)';
                                                } elseif (strpos($status, 'review') !== false || strpos($status, 'pending') !== false) {
                                                    $badge_color = '#e8734a'; 
                                                    $badge_bg = 'rgba(232, 115, 74, 0.1)';
                                                }
                                            ?>
                                            <span class="status-badge" style="color: <?php echo $badge_color; ?>; background: <?php echo $badge_bg; ?>;">
                                                <?php echo htmlspecialchars($record['risk_status']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div style="text-align: center; color: #6b7488; padding: 20px; font-size: 0.9rem;">
                            No individual farm data lines parsed yet. Upload an EUDR compliance CSV spreadsheet above to see rows populate automatically.
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Right Column Pane: Secondary System Tools -->
            <div class="panel">
                <div class="panel-title">System Tools</div>
                <div class="action-list">
                    <div class="action-card">
                        <h4>Run EUDR Audit</h4>
                        <p>Automated validation engine tracking geocoordinates against global forest boundaries.</p>
                    </div>
                    <div class="action-card">
                        <h4>Export Documentation</h4>
                        <p>Compile verified audit tracks into certified PDF clear documents.</p>
                    </div>
                </div>
            </div>

        </div>

    </div>

</body>
</html>
<?php
/**
 * ksf_fa_downloader - FA Module Downloader
 * 
 * Lists available ksf_FA_* modules from GitHub/Packagist
 * and downloads them to the FA modules directory.
 * 
 * Usage: Access via FA Modules > Download New Modules
 */

// Security check
if (!defined('TB_PREF')) {
    die('Direct access not allowed');
}

/**
 * Get list of available ksf_FA_* modules from GitHub API
 * Dynamically fetches repos from GitHub to avoid hardcoding
 */
function fa_downloader_get_available_modules(): array
{
    $modules = [];
    
    // Try to fetch from GitHub API first (dynamic)
    $token = getenv('GITHUB_TOKEN') ?: '';
    $headers = [];
    if ($token) {
        $headers[] = "Authorization: token {$token}";
    }
    
    // Fetch repos from GitHub API (ksfraser repos starting with ksf_FA_)
    $url = "https://api.github.com/users/ksfraser/repos?per_page=100&type=public";
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_USERAGENT => 'ksf_fa_downloader',
    ]);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    $known_modules = [];
    
    if ($http_code === 200 && $response) {
        // Dynamic: parse GitHub API response
        $repos = json_decode($response, true);
        if (is_array($repos)) {
            foreach ($repos as $repo) {
                $name = $repo['name'] ?? '';
                if (strpos($name, 'ksf_FA_') === 0) {
                    $desc = $repo['description'] ?? 'FA Module';
                    // Convert repo name to Packagist format
                    $packagist = 'ksfraser/' . strtolower(str_replace('_', '-', $name));
                    $known_modules[$name] = ['desc' => $desc, 'packagist' => $packagist];
                }
            }
        }
    }
    
    // Fallback: hardcoded list if API fails
    if (empty($known_modules)) {
        $known_modules = [
            'ksf_FA_Assets' => ['desc' => 'Equipment assets with depreciation tracking', 'packagist' => 'ksfraser/ksf_fa_assets'],
            'ksf_FA_Subscriptions' => ['desc' => 'On-demand recurring billing', 'packagist' => 'ksfraser/ksf_fa_subscriptions'],
            'ksf_FA_Service' => ['desc' => 'Field service and work orders', 'packagist' => 'ksfraser/ksf_fa_service'],
            'ksf_FA_KnowledgeBase' => ['desc' => 'FAQ and knowledge base', 'packagist' => 'ksfraser/ksf_fa_knowledgebase'],
            'ksf_FA_Fleet' => ['desc' => 'Vehicle fleet with inspections', 'packagist' => 'ksfraser/ksf_fa_fleet'],
            'ksf_FA_TravelExpense' => ['desc' => 'Travel and expense management', 'packagist' => 'ksfraser/ksf_fa_travelexpense'],
            'ksf_FA_Calendar' => ['desc' => 'Calendar integration', 'packagist' => 'ksfraser/ksf_fa_calendar'],
            'ksf_FA_CampaignBuilder' => ['desc' => 'Marketing campaign builder', 'packagist' => 'ksfraser/ksf_fa_campaignbuilder'],
            'ksf_FA_CRM' => ['desc' => 'Customer relationship management', 'packagist' => 'ksfraser/ksf_fa_crm'],
            'ksf_FA_Documents' => ['desc' => 'Document management', 'packagist' => 'ksfraser/ksf_fa_documents'],
            'ksf_FA_EmailManager' => ['desc' => 'Email campaign management', 'packagist' => 'ksfraser/ksf_fa_emailmanager'],
            'ksf_FA_Forms' => ['desc' => 'Dynamic form builder', 'packagist' => 'ksfraser/ksf_fa_forms'],
            'ksf_FA_HRM' => ['desc' => 'Human resources management', 'packagist' => 'ksfraser/ksf_fa_hrm'],
            'ksf_FA_JobDescriptions' => ['desc' => 'Job description management', 'packagist' => 'ksfraser/ksf_fa_jobdescriptions'],
            'ksf_FA_Leave' => ['desc' => 'Leave management', 'packagist' => 'ksfraser/ksf_fa_leave'],
            'ksf_FA_MRP' => ['desc' => 'Manufacturing resource planning', 'packagist' => 'ksfraser/ksf_fa_mrp'],
            'ksf_FA_Notes' => ['desc' => 'Internal notes system', 'packagist' => 'ksfraser/ksf_fa_notes'],
            'ksf_FA_Onboarding' => ['desc' => 'Employee onboarding', 'packagist' => 'ksfraser/ksf_fa_onboarding'],
            'ksf_FA_OrgChart' => ['desc' => 'Organization chart', 'packagist' => 'ksfraser/ksf_fa_orgchart'],
            'ksf_FA_Performance' => ['desc' => 'Performance management', 'packagist' => 'ksfraser/ksf_fa_performance'],
            'ksf_FA_ProjectManagement' => ['desc' => 'Project management', 'packagist' => 'ksfraser/ksf_fa_projectmanagement'],
            'ksf_FA_Recruitment' => ['desc' => 'Recruitment management', 'packagist' => 'ksfraser/ksf_fa_recruitment'],
            'ksf_FA_Roster' => ['desc' => 'Staff rostering', 'packagist' => 'ksfraser/ksf_fa_roster'],
            'ksf_FA_Teams' => ['desc' => 'Team management', 'packagist' => 'ksfraser/ksf_fa_teams'],
            'ksf_FA_Timesheets' => ['desc' => 'Time tracking', 'packagist' => 'ksfraser/ksf_fa_timesheets'],
            'ksf_FA_Tracking' => ['desc' => 'Link tracking', 'packagist' => 'ksfraser/ksf_fa_tracking'],
            'ksf_FA_Training' => ['desc' => 'Training management', 'packagist' => 'ksfraser/ksf_fa_training'],
            'ksf_FA_WarrantyManagement' => ['desc' => 'Warranty tracking', 'packagist' => 'ksfraser/ksf_fa_warrantymanagement'],
            'ksf_FA_Workflow' => ['desc' => 'Workflow automation', 'packagist' => 'ksfraser/ksf_fa_workflow'],
            'ksf_FA_AsteriskPBX' => ['desc' => 'Asterisk PBX integration', 'packagist' => 'ksfraser/ksf_fa_asteriskpbx'],
            'ksf_FA_API' => ['desc' => 'REST API for FA', 'packagist' => 'ksfraser/ksf_fa_api'],
        ];
    }
    
    // Check which are already installed
    $modules_dir = dirname(__FILE__) . '/../../modules/';
    $installed = [];
    if (is_dir($modules_dir)) {
        $installed = scandir($modules_dir);
    }
    
    foreach ($known_modules as $dir => $info) {
        $modules[] = [
            'name' => $dir,
            'description' => $info['desc'],
            'packagist' => $info['packagist'],
            'installed' => in_array($dir, $installed),
            'directory' => $dir,
        ];
    }
    
    return $modules;
}

/**
 * Download a module from GitHub to the modules directory
 */
function fa_downloader_download_module(string $module_name, string $source = 'github'): array
{
    $result = ['success' => false, 'message' => '', 'module' => $module_name];
    
    // Determine download URL
    if ($source === 'github') {
        $url = "https://github.com/ksfraser/{$module_name}/archive/refs/heads/main.zip";
    } else {
        $url = "https://api.github.com/repos/ksfraser/{$module_name}/zipball/main";
    }
    
    // Use token from environment only (no hardcoded fallback)
    $token = getenv('GITHUB_TOKEN') ?: '';
    
    // Download to temp file
    $tmp_file = tempnam(sys_get_temp_dir(), 'fa_dl_');
    if (!$tmp_file) {
        $result['message'] = 'Failed to create temp file';
        return $result;
    }
    
    // Use curl to download
    $ch = curl_init($url);
    $fp = fopen($tmp_file, 'w');
    
    $curl_options = [
        CURLOPT_FILE => $fp,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_FAILONERROR => true,
    ];
    
    // Only add Authorization header if token exists
    if ($token) {
        $curl_options[CURLOPT_HTTPHEADER] = ["Authorization: token {$token}"];
    }
    
    curl_setopt_array($ch, $curl_options);
    
    $success = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);
    fclose($fp);
    
    if (!$success) {
        unlink($tmp_file);
        $result['message'] = "Download failed: {$error}";
        return $result;
    }
    
    // Extract to modules directory
    $modules_dir = dirname(__FILE__) . '/../../modules/';
    if (!is_dir($modules_dir)) {
        $result['message'] = 'FA modules directory not found';
        unlink($tmp_file);
        return $result;
    }
    
    // Extract zip
    $zip = new ZipArchive();
    if ($zip->open($tmp_file) === TRUE) {
        // Find the root directory in the zip
        $root = $zip->getNameIndex(0);
        $zip->extractTo($modules_dir);
        $zip->close();
        
        // Rename directory if needed (GitHub creates {repo}-{branch} format)
        $extracted = $modules_dir . rtrim($root, '/');
        $target = $modules_dir . $module_name;
        
        if (is_dir($extracted) && $extracted !== $target) {
            if (is_dir($target)) {
                rename($extracted, $target . '_new');
            } else {
                rename($extracted, $target);
            }
        }
        
        $result['success'] = true;
        $result['message'] = "Module {$module_name} downloaded successfully. It will appear in FA Module Admin for activation.";
    } else {
        $result['message'] = 'Failed to extract zip file';
    }
    
    unlink($tmp_file);
    return $result;
}

/**
 * Render the downloader page
 */
function fa_downloader_render_page(): void
{
    $modules = fa_downloader_get_available_modules();
    
    echo "<h2>Download FA Modules</h2>";
    echo "<p>Select modules to download. After downloading, go to <b>Setup > Modules Administration</b> to activate them.</p>";
    
    // Handle download request
    if (!empty($_POST['download_module'])) {
        $module = $_POST['download_module'];
        $result = fa_downloader_download_module($module);
        
        if ($result['success']) {
            display_notification("✅ " . $result['message']);
        } else {
            display_error("❌ " . $result['message']);
        }
    }
    
    echo "<form method='post'>";
    echo "<table class='tablestyle'>";
    echo "<tr><th>Module</th><th>Description</th><th>Status</th><th>Action</th></tr>";
    
    foreach ($modules as $module) {
        $status = $module['installed'] ? '<span style="color:green">✓ Installed</span>' : '<span style="color:orange">Not Installed</span>';
        $action = $module['installed'] 
            ? 'Installed (use FA Modules to activate)'
            : "<button type='submit' name='download_module' value='" . $module['name'] . "' class='button'>Download</button>";
        
        echo "<tr>";
        echo "<td><b>" . htmlspecialchars($module['name']) . "</b></td>";
        echo "<td>" . htmlspecialchars($module['description']) . "</td>";
        echo "<td>" . $status . "</td>";
        echo "<td>" . $action . "</td>";
        echo "</tr>";
    }
    
    echo "</table>";
    echo "</form>";
}

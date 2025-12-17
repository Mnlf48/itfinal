<?php
session_start();
require_once '../db_connect.php';

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role_id'] != 1) {
    header("Location: ../index.php");
    exit();
}

// Get ticket volume by category
$category_query = "SELECT c.category_name, COUNT(t.ticket_id) as total FROM categories c LEFT JOIN tickets t ON c.category_id = t.category_id GROUP BY c.category_id, c.category_name ORDER BY total DESC";
$category_result = mysqli_query($conn, $category_query);
$category_data = array();
$category_total = 0;
while ($row = mysqli_fetch_assoc($category_result)) {
    $category_data[] = $row;
    $category_total += $row['total'];
}

// Get ticket volume by priority
$priority_query = "SELECT p.priority_name, COUNT(t.ticket_id) as total FROM priorities p LEFT JOIN tickets t ON p.priority_id = t.priority_id GROUP BY p.priority_id, p.priority_name ORDER BY p.priority_level DESC";
$priority_result = mysqli_query($conn, $priority_query);
$priority_data = array();
$priority_total = 0;
while ($row = mysqli_fetch_assoc($priority_result)) {
    $priority_data[] = $row;
    $priority_total += $row['total'];
}

// Get ticket volume by status
$status_query = "SELECT s.status_name, COUNT(t.ticket_id) as total FROM statuses s LEFT JOIN tickets t ON s.status_id = t.status_id GROUP BY s.status_id, s.status_name ORDER BY total DESC";
$status_result = mysqli_query($conn, $status_query);
$status_data = array();
$status_total = 0;
while ($row = mysqli_fetch_assoc($status_result)) {
    $status_data[] = $row;
    $status_total += $row['total'];
}

// Get resolution speed
$resolution_query = "SELECT 
    CASE 
        WHEN TIMESTAMPDIFF(HOUR, created_at, resolved_at) <= 24 THEN '0-24 hours'
        WHEN TIMESTAMPDIFF(HOUR, created_at, resolved_at) <= 48 THEN '24-48 hours'
        WHEN TIMESTAMPDIFF(HOUR, created_at, resolved_at) <= 72 THEN '48-72 hours'
        ELSE '72+ hours'
    END as time_range,
    COUNT(*) as total
FROM tickets
WHERE resolved_at IS NOT NULL
GROUP BY time_range
ORDER BY FIELD(time_range, '0-24 hours', '24-48 hours', '48-72 hours', '72+ hours')";
$resolution_result = mysqli_query($conn, $resolution_query);
$resolution_data = array();
while ($row = mysqli_fetch_assoc($resolution_result)) {
    $resolution_data[] = $row;
}

// Get technician performance
$tech_perf_query = "SELECT 
    u.full_name,
    COUNT(tp.ticket_id) as total_resolved,
    COALESCE(AVG(tp.resolution_time_minutes), 0) as avg_resolution
FROM users u
LEFT JOIN technician_performance tp ON u.user_id = tp.technician_id AND tp.resolved_at IS NOT NULL
WHERE u.role_id = 2 AND u.is_active = 1
GROUP BY u.user_id, u.full_name
ORDER BY total_resolved DESC
LIMIT 10";
$tech_perf_result = mysqli_query($conn, $tech_perf_query);
$tech_perf_data = array();
while ($row = mysqli_fetch_assoc($tech_perf_result)) {
    $tech_perf_data[] = $row;
}

// Get department load
$dept_load_query = "SELECT 
    d.department_name,
    COUNT(t.ticket_id) as total
FROM departments d
LEFT JOIN users u ON d.department_id = u.department_id
LEFT JOIN tickets t ON u.user_id = t.user_id
WHERE d.is_active = 1
GROUP BY d.department_id, d.department_name
ORDER BY total DESC";
$dept_load_result = mysqli_query($conn, $dept_load_query);
$dept_load_data = array();
$dept_total = 0;
while ($row = mysqli_fetch_assoc($dept_load_result)) {
    $dept_load_data[] = $row;
    $dept_total += $row['total'];
}

// Set page title
$page_title = "Analytics";
$page_subtitle = "System performance insights";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics - E-Corporation</title>
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    
    <style>
        .chart-container {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: var(--shadow);
            margin-bottom: 30px;
        }
        
        .chart-wrapper {
            position: relative;
            height: 300px;
            margin-top: 20px;
        }
        
        .chart-title {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        /* Print Stylesheet - Convert charts to tables */
        @media print {
            /* Hide non-printable elements */
            .sidebar,
            .topbar,
            .btn,
            .page-header > div:last-child,
            .no-print {
                display: none !important;
            }
            
            /* Reset layout */
            body {
                background: white !important;
            }
            
            .main-content {
                margin-left: 0 !important;
                padding: 0 !important;
            }
            
            .dashboard-container {
                padding: 0 !important;
            }
            
            /* Print Header */
            .print-header {
                display: block !important;
                text-align: center;
                margin-bottom: 20px;
                padding-bottom: 10px;
                border-bottom: 2px solid #000;
            }
            
            .print-title {
                font-size: 18pt;
                font-weight: bold;
                margin-bottom: 5px;
            }
            
            .print-date {
                font-size: 10pt;
                color: #666;
            }
            
            /* Hide charts, show tables */
            .chart-wrapper {
                display: none !important;
            }
            
            .print-table {
                display: table !important;
                width: 100% !important;
                border-collapse: collapse !important;
                margin-top: 10px !important;
                page-break-inside: avoid !important;
            }
            
            .chart-container {
                box-shadow: none !important;
                page-break-inside: avoid !important;
                margin-bottom: 20px !important;
            }
            
            /* Table styling */
            .print-table thead {
                display: table-header-group !important;
            }
            
            .print-table th {
                border: 1px solid #000 !important;
                padding: 8px !important;
                background: #e0e0e0 !important;
                font-weight: bold !important;
                text-align: left !important;
                font-size: 10pt !important;
            }
            
            .print-table td {
                border: 1px solid #000 !important;
                padding: 6px !important;
                font-size: 10pt !important;
            }
            
            .chart-title {
                font-size: 14pt !important;
                margin-bottom: 10px !important;
            }
            
            /* Page settings */
            @page {
                size: A4;
                margin: 1cm;
            }
        }
        
        /* Hide print tables on screen */
        .print-table {
            display: none;
        }
        
        .print-header {
            display: none;
        }
    </style>
</head>
<body>
    <?php include 'includes/sidebar.php'; ?>
    
    <div class="main-content">
        <?php include 'includes/topbar.php'; ?>
        
        <div class="dashboard-container">
            <!-- Print Header -->
            <div class="print-header">
                <div class="print-title">E-Corporation IT Support - Analytics Report</div>
                <div class="print-date">Generated: <?php echo date('F d, Y h:i A'); ?></div>
            </div>
            
            <div class="page-header">
                <div>
                    <h2 class="section-title">System Analytics</h2>
                </div>
                <button onclick="window.print()" class="btn btn-primary">
                    <i class="fas fa-print"></i>
                    Print Analytics
                </button>
            </div>
            
            <!-- Status Distribution (Pie Chart) -->
            <div class="chart-container">
                <div class="chart-title">
                    <i class="fas fa-chart-pie" style="color: var(--primary-color);"></i>
                    Ticket Status Distribution
                </div>
                
                <!-- Chart (screen only) -->
                <div class="chart-wrapper">
                    <canvas id="statusChart"></canvas>
                </div>
                
                <!-- Table (print only) -->
                <table class="print-table">
                    <thead>
                        <tr>
                            <th>Status</th>
                            <th>Total Tickets</th>
                            <th>Percentage</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($status_data as $stat): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($stat['status_name']); ?></td>
                                <td><?php echo $stat['total']; ?></td>
                                <td><?php echo $status_total > 0 ? round(($stat['total'] / $status_total) * 100, 1) : 0; ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                        <tr style="font-weight: bold;">
                            <td>TOTAL</td>
                            <td><?php echo $status_total; ?></td>
                            <td>100%</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            
            <!-- Priority Distribution (Pie Chart) -->
            <div class="chart-container">
                <div class="chart-title">
                    <i class="fas fa-chart-pie" style="color: var(--primary-color);"></i>
                    Priority Distribution
                </div>
                
                <!-- Chart (screen only) -->
                <div class="chart-wrapper">
                    <canvas id="priorityChart"></canvas>
                </div>
                
                <!-- Table (print only) -->
                <table class="print-table">
                    <thead>
                        <tr>
                            <th>Priority</th>
                            <th>Total Tickets</th>
                            <th>Percentage</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($priority_data as $pri): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($pri['priority_name']); ?></td>
                                <td><?php echo $pri['total']; ?></td>
                                <td><?php echo $priority_total > 0 ? round(($pri['total'] / $priority_total) * 100, 1) : 0; ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                        <tr style="font-weight: bold;">
                            <td>TOTAL</td>
                            <td><?php echo $priority_total; ?></td>
                            <td>100%</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            
            <!-- Category Distribution (Pie Chart) -->
            <div class="chart-container">
                <div class="chart-title">
                    <i class="fas fa-chart-pie" style="color: var(--primary-color);"></i>
                    Category Share
                </div>
                
                <!-- Chart (screen only) -->
                <div class="chart-wrapper">
                    <canvas id="categoryChart"></canvas>
                </div>
                
                <!-- Table (print only) -->
                <table class="print-table">
                    <thead>
                        <tr>
                            <th>Category</th>
                            <th>Total Tickets</th>
                            <th>Percentage</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($category_data as $cat): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($cat['category_name']); ?></td>
                                <td><?php echo $cat['total']; ?></td>
                                <td><?php echo $category_total > 0 ? round(($cat['total'] / $category_total) * 100, 1) : 0; ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                        <tr style="font-weight: bold;">
                            <td>TOTAL</td>
                            <td><?php echo $category_total; ?></td>
                            <td>100%</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            
            <!-- Department Distribution (Pie Chart) -->
            <div class="chart-container">
                <div class="chart-title">
                    <i class="fas fa-chart-pie" style="color: var(--primary-color);"></i>
                    Department Share
                </div>
                
                <!-- Chart (screen only) -->
                <div class="chart-wrapper">
                    <canvas id="departmentChart"></canvas>
                </div>
                
                <!-- Table (print only) -->
                <table class="print-table">
                    <thead>
                        <tr>
                            <th>Department</th>
                            <th>Total Tickets</th>
                            <th>Percentage</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($dept_load_data as $dept): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($dept['department_name']); ?></td>
                                <td><?php echo $dept['total']; ?></td>
                                <td><?php echo $dept_total > 0 ? round(($dept['total'] / $dept_total) * 100, 1) : 0; ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                        <tr style="font-weight: bold;">
                            <td>TOTAL</td>
                            <td><?php echo $dept_total; ?></td>
                            <td>100%</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            
            <!-- Resolution Speed (Bar Chart on screen, Table on print) -->
            <div class="chart-container">
                <div class="chart-title">
                    <i class="fas fa-chart-bar" style="color: var(--primary-color);"></i>
                    Resolution Speed Distribution
                </div>
                
                <!-- Chart (screen only) -->
                <div class="chart-wrapper">
                    <canvas id="resolutionChart"></canvas>
                </div>
                
                <!-- Table (print only) -->
                <table class="print-table">
                    <thead>
                        <tr>
                            <th>Time Range</th>
                            <th>Total Tickets</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($resolution_data as $res): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($res['time_range']); ?></td>
                                <td><?php echo $res['total']; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Technician Performance (Bar Chart on screen, Table on print) -->
            <div class="chart-container">
                <div class="chart-title">
                    <i class="fas fa-chart-bar" style="color: var(--primary-color);"></i>
                    Top Technician Performance
                </div>
                
                <!-- Chart (screen only) -->
                <div class="chart-wrapper">
                    <canvas id="techPerfChart"></canvas>
                </div>
                
                <!-- Table (print only) -->
                <table class="print-table">
                    <thead>
                        <tr>
                            <th>Technician</th>
                            <th>Tickets Resolved</th>
                            <th>Avg Resolution Time (min)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tech_perf_data as $tech): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($tech['full_name']); ?></td>
                                <td><?php echo $tech['total_resolved']; ?></td>
                                <td><?php echo round($tech['avg_resolution'], 0); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <script src="../assets/js/dashboard.js"></script>
    <script>
        // Status Distribution Pie Chart
        const statusCtx = document.getElementById('statusChart').getContext('2d');
        new Chart(statusCtx, {
            type: 'pie',
            data: {
                labels: <?php echo json_encode(array_column($status_data, 'status_name')); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_column($status_data, 'total')); ?>,
                    backgroundColor: [
                        '#3B82F6', '#10B981', '#F59E0B', '#EF4444', 
                        '#8B5CF6', '#EC4899', '#6B7280', '#14B8A6'
                    ]
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'right'
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                const value = context.parsed;
                                const percentage = ((value / total) * 100).toFixed(1);
                                return context.label + ': ' + value + ' (' + percentage + '%)';
                            }
                        }
                    }
                }
            }
        });
        
        // Priority Distribution Pie Chart
        const priorityCtx = document.getElementById('priorityChart').getContext('2d');
        new Chart(priorityCtx, {
            type: 'pie',
            data: {
                labels: <?php echo json_encode(array_column($priority_data, 'priority_name')); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_column($priority_data, 'total')); ?>,
                    backgroundColor: ['#DC2626', '#F97316', '#F59E0B', '#10B981']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'right'
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                const value = context.parsed;
                                const percentage = ((value / total) * 100).toFixed(1);
                                return context.label + ': ' + value + ' (' + percentage + '%)';
                            }
                        }
                    }
                }
            }
        });
        
        // Category Distribution Pie Chart
        const categoryCtx = document.getElementById('categoryChart').getContext('2d');
        new Chart(categoryCtx, {
            type: 'pie',
            data: {
                labels: <?php echo json_encode(array_column($category_data, 'category_name')); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_column($category_data, 'total')); ?>,
                    backgroundColor: [
                        '#DC2626', '#F97316', '#F59E0B', '#10B981',
                        '#3B82F6', '#8B5CF6', '#EC4899', '#6B7280'
                    ]
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'right'
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                const value = context.parsed;
                                const percentage = ((value / total) * 100).toFixed(1);
                                return context.label + ': ' + value + ' (' + percentage + '%)';
                            }
                        }
                    }
                }
            }
        });
        
        // Department Distribution Pie Chart
        const deptCtx = document.getElementById('departmentChart').getContext('2d');
        new Chart(deptCtx, {
            type: 'pie',
            data: {
                labels: <?php echo json_encode(array_column($dept_load_data, 'department_name')); ?>,
                datasets: [{
                    data: <?php echo json_encode(array_column($dept_load_data, 'total')); ?>,
                    backgroundColor: [
                        '#DC2626', '#F97316', '#F59E0B', '#10B981',
                        '#3B82F6', '#8B5CF6', '#EC4899', '#6B7280'
                    ]
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'right'
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                const value = context.parsed;
                                const percentage = ((value / total) * 100).toFixed(1);
                                return context.label + ': ' + value + ' (' + percentage + '%)';
                            }
                        }
                    }
                }
            }
        });
        
        // Resolution Speed Bar Chart
        const resolutionCtx = document.getElementById('resolutionChart').getContext('2d');
        new Chart(resolutionCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_column($resolution_data, 'time_range')); ?>,
                datasets: [{
                    label: 'Tickets',
                    data: <?php echo json_encode(array_column($resolution_data, 'total')); ?>,
                    backgroundColor: '#3B82F6'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1
                        }
                    }
                }
            }
        });
        
        // Technician Performance Bar Chart
        const techPerfCtx = document.getElementById('techPerfChart').getContext('2d');
        new Chart(techPerfCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_column($tech_perf_data, 'full_name')); ?>,
                datasets: [{
                    label: 'Tickets Resolved',
                    data: <?php echo json_encode(array_column($tech_perf_data, 'total_resolved')); ?>,
                    backgroundColor: '#10B981'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                indexAxis: 'y',
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    x: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1
                        }
                    }
                }
            }
        });
    </script>
</body>
</html>

<?php
mysqli_close($conn);
?>
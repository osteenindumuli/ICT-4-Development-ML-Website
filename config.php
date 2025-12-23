<?php
// config.php - Database Configuration
class Database {
    private $host = "localhost";
    private $db_name = "ict4d_predictor";
    private $username = "root";
    private $password = "";
    public $conn;

    public function getConnection() {
        $this->conn = null;
        try {
            $this->conn = new PDO(
                "mysql:host=" . $this->host . ";dbname=" . $this->db_name,
                $this->username,
                $this->password
            );
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->conn->exec("set names utf8");
        } catch(PDOException $e) {
            echo "Connection error: " . $e->getMessage();
        }
        return $this->conn;
    }
}

// ===============================
// database_setup.sql - Run this to create the database
// ===============================
/*

*/

// ===============================
// MLPredictor.php - Machine Learning Logic
// ===============================
class MLPredictor {
    private $weights = [
        'budget' => 0.15,
        'population' => 0.10,
        'internetAccess' => 0.20,
        'literacyRate' => 0.18,
        'duration' => 0.12,
        'projectType' => 0.15,
        'infrastructure' => 0.10
    ];

    private $projectTypeScores = [
        'education' => 0.85,
        'healthcare' => 0.78,
        'agriculture' => 0.82,
        'finance' => 0.88,
        'governance' => 0.75
    ];

    private $infrastructureScores = [
        'low' => 0.60,
        'medium' => 0.80,
        'high' => 0.95
    ];

    private function normalize($value, $min, $max) {
        if ($max == $min) return 0;
        return ($value - $min) / ($max - $min);
    }

    public function predict($data) {
        $score = 0;

        // Budget score
        $budgetScore = $this->normalize(min($data['budget'], 1000000), 1000, 1000000);
        $score += $budgetScore * $this->weights['budget'];

        // Population score (inverse)
        $popScore = 1 - $this->normalize(min($data['population'], 100000), 100, 100000);
        $score += $popScore * $this->weights['population'];

        // Internet access score
        $internetScore = $data['internet_access'] / 100;
        $score += $internetScore * $this->weights['internetAccess'];

        // Literacy rate score
        $literacyScore = $data['literacy_rate'] / 100;
        $score += $literacyScore * $this->weights['literacyRate'];

        // Duration score (optimal 12-24 months)
        $durationScore = 1 - abs($data['duration'] - 18) / 60;
        $durationScore = max(0, $durationScore);
        $score += $durationScore * $this->weights['duration'];

        // Project type score
        $typeScore = $this->projectTypeScores[$data['project_type']] ?? 0.7;
        $score += $typeScore * $this->weights['projectType'];

        // Infrastructure score
        $infraScore = $this->infrastructureScores[$data['infrastructure_level']] ?? 0.7;
        $score += $infraScore * $this->weights['infrastructure'];

        // Add controlled variance
        $variance = (mt_rand() / mt_getrandmax() - 0.5) * 0.1;
        $score = max(0, min(1, $score + $variance));

        return [
            'success_probability' => $score,
            'confidence' => 0.85 + (mt_rand() / mt_getrandmax()) * 0.1,
            'factors' => [
                'budget' => $budgetScore,
                'population' => $popScore,
                'internet' => $internetScore,
                'literacy' => $literacyScore,
                'duration' => $durationScore,
                'project_type' => $typeScore,
                'infrastructure' => $infraScore
            ]
        ];
    }
}

// ===============================
// api.php - RESTful API Endpoints
// ===============================

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST, GET, PUT, DELETE");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

$database = new Database();
$db = $database->getConnection();
$predictor = new MLPredictor();

$method = $_SERVER['REQUEST_METHOD'];
$request = isset($_GET['request']) ? $_GET['request'] : '';

switch($method) {
    case 'POST':
        if ($request == 'predict') {
            handlePrediction($db, $predictor);
        }
        break;
    
    case 'GET':
        if ($request == 'projects') {
            getProjects($db);
        } elseif ($request == 'statistics') {
            getStatistics($db);
        } elseif ($request == 'performance') {
            getModelPerformance($db);
        }
        break;
    
    default:
        http_response_code(405);
        echo json_encode(["message" => "Method not allowed"]);
        break;
}

function handlePrediction($db, $predictor) {
    $data = json_decode(file_get_contents("php://input"), true);
    
    if (!$data) {
        http_response_code(400);
        echo json_encode(["error" => "Invalid input"]);
        return;
    }
    
    // Validate required fields
    $required = ['project_name', 'budget', 'population', 'internet_access', 
                 'literacy_rate', 'duration', 'project_type', 'infrastructure_level'];
    
    foreach ($required as $field) {
        if (!isset($data[$field])) {
            http_response_code(400);
            echo json_encode(["error" => "Missing field: $field"]);
            return;
        }
    }
    
    // Make prediction
    $prediction = $predictor->predict($data);
    
    try {
        // Insert project
        $query = "INSERT INTO projects (project_name, budget, population, internet_access, 
                  literacy_rate, duration, project_type, infrastructure_level, predicted_success) 
                  VALUES (:name, :budget, :pop, :internet, :literacy, :duration, :type, :infra, :pred)";
        
        $stmt = $db->prepare($query);
        $stmt->bindParam(":name", $data['project_name']);
        $stmt->bindParam(":budget", $data['budget']);
        $stmt->bindParam(":pop", $data['population']);
        $stmt->bindParam(":internet", $data['internet_access']);
        $stmt->bindParam(":literacy", $data['literacy_rate']);
        $stmt->bindParam(":duration", $data['duration']);
        $stmt->bindParam(":type", $data['project_type']);
        $stmt->bindParam(":infra", $data['infrastructure_level']);
        
        $predSuccess = $prediction['success_probability'] * 100;
        $stmt->bindParam(":pred", $predSuccess);
        
        $stmt->execute();
        $projectId = $db->lastInsertId();
        
        // Insert prediction details
        $query2 = "INSERT INTO predictions (project_id, success_probability, confidence_level, 
                   budget_score, population_score, internet_score, literacy_score, 
                   duration_score, type_score, infrastructure_score) 
                   VALUES (:pid, :prob, :conf, :budget, :pop, :internet, :lit, :dur, :type, :infra)";
        
        $stmt2 = $db->prepare($query2);
        $stmt2->bindParam(":pid", $projectId);
        $stmt2->bindParam(":prob", $prediction['success_probability']);
        $stmt2->bindParam(":conf", $prediction['confidence']);
        $stmt2->bindParam(":budget", $prediction['factors']['budget']);
        $stmt2->bindParam(":pop", $prediction['factors']['population']);
        $stmt2->bindParam(":internet", $prediction['factors']['internet']);
        $stmt2->bindParam(":lit", $prediction['factors']['literacy']);
        $stmt2->bindParam(":dur", $prediction['factors']['duration']);
        $stmt2->bindParam(":type", $prediction['factors']['project_type']);
        $stmt2->bindParam(":infra", $prediction['factors']['infrastructure']);
        
        $stmt2->execute();
        
        http_response_code(201);
        echo json_encode([
            "message" => "Prediction successful",
            "project_id" => $projectId,
            "prediction" => $prediction
        ]);
        
    } catch(PDOException $e) {
        http_response_code(500);
        echo json_encode(["error" => "Database error: " . $e->getMessage()]);
    }
}

function getProjects($db) {
    $query = "SELECT p.*, pr.success_probability, pr.confidence_level 
              FROM projects p 
              LEFT JOIN predictions pr ON p.id = pr.project_id 
              ORDER BY p.created_at DESC LIMIT 50";
    
    $stmt = $db->prepare($query);
    $stmt->execute();
    
    $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode($projects);
}

function getStatistics($db) {
    $stats = [];
    
    // Total projects
    $query = "SELECT COUNT(*) as total FROM projects";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $stats['total_projects'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    // Average success rate
    $query = "SELECT AVG(predicted_success) as avg_success FROM projects";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $stats['avg_success_rate'] = round($stmt->fetch(PDO::FETCH_ASSOC)['avg_success'], 2);
    
    // Projects by type
    $query = "SELECT project_type, COUNT(*) as count, AVG(predicted_success) as avg_success 
              FROM projects GROUP BY project_type";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $stats['by_type'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // High success projects
    $query = "SELECT COUNT(*) as count FROM projects WHERE predicted_success >= 80";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $stats['high_success_count'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
    
    echo json_encode($stats);
}

function getModelPerformance($db) {
    $query = "SELECT * FROM model_performance ORDER BY training_date DESC LIMIT 1";
    $stmt = $db->prepare($query);
    $stmt->execute();
    
    $performance = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode($performance);
}

 X
?>
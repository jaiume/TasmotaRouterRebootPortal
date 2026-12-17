<?php
	require_once 'config.php';
	require_once 'functions.php';
	
	
	
	// Check if action parameter is set
	if(!isset($_POST['action'])) {
		echo json_encode(['status' => 'error', 'message' => 'Action parameter is missing']);
		exit;
	}
	
	$action = $_POST['action'];
	
	    switch($action) {
        case 'status':
            echo json_encode(['status' => read_listener_status()]);
            exit;
		
		case 'generate':
		// Define the path to the service definition text file
		$serviceDefinitionFilePath = __DIR__ . "/$service_definition_template";
		
		// Read the service definition from the text file
		$serviceFileContent = file_get_contents($serviceDefinitionFilePath);
		
		// Replace placeholder with the actual directory path
		$serviceFileContent = str_replace('/path/to/your', __DIR__, $serviceFileContent);
		
		// Define the path to the output service definition file
		$outputFilePath = __DIR__ . "/$service_definition_file";
		
		// Write the service file
		file_put_contents($outputFilePath, $serviceFileContent);
		
		// Check if the file was written successfully
		$message = file_exists($outputFilePath) ? 'The Service file generated successfully, the files is $outputFilePath. /nPlease create a link to this file in your service definition configuration directory (e.g. /etc/systemd/system) and then enable the service' : 'Failed to generate service file';
		break;
        
		default:
        echo json_encode(['status' => 'error', 'message' => 'Invalid action parameter']);
        exit;
	}
	
	echo json_encode(['status' => $return_var == 0 ? 'success' : 'error', 'message' => $message]);
	
	

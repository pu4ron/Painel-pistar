<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw_post_data = file_get_contents("php://input");
    parse_str($raw_post_data, $post_array);
    
    $valor = isset($post_array['value']) ? trim($post_array['value']) : null;
    $modo = isset($post_array['mode']) ? trim($post_array['mode']) : null;

    // Log para depuraзгo
    error_log("Raw POST: " . $raw_post_data);
    //error_log("Valor recebido: '$valor', Modo: '$modo'");

    if (!$valor || !$modo) {
        http_response_code(400);
        //error_log("Campos ausentes. Valor: '$valor', Modo: '$modo'");
        //echo "Campos ausentes. Valor ou modo invбlido.";
        exit;
    }

    $valor = escapeshellarg($valor);
    
    switch ($modo) {
        case 'DSTAR':
            $command = "sudo pistar-link $valor";
            break;
        case 'DMRPlus':
            $command = "/opt/DMRPlus/dvswitch.sh tune $valor";
            break;
        case 'BM':
            $command = "/opt/DMR/dvswitch.sh tune $valor";
            break;
        default:
            http_response_code(400);
            //error_log("Modo desconhecido: $modo");
            //echo "Modo desconhecido: $modo";
            exit;
    }

    $output = shell_exec("$command 2>&1");
    //echo "Sucesso! Saнda: " . ($output ?: "Nenhuma saнda.");
} else {
    http_response_code(400);
    //echo "Requisiзгo invбlida.";
}
?>
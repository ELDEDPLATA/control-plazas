<?php
// Envío de correo por SMTP, sin librerías externas. La configuración está en config_correo.php.

function config_correo() {
    $archivo = __DIR__ . '/config_correo.php';
    return is_file($archivo) ? (require $archivo) : ['activo' => false];
}

// Busca el archivo de certificados raíz que PHP necesita para verificar a Gmail. En XAMPP casi nunca está configurado en php.ini.
function ca_certificados($cfg) {
    $candidatos = [$cfg['cafile'] ?? '', ini_get('openssl.cafile'), ini_get('curl.cainfo'),
        dirname(PHP_BINARY) . '/curl-ca-bundle.crt', dirname(PHP_BINARY) . '/../apache/bin/curl-ca-bundle.crt',
        'C:/xampp/apache/bin/curl-ca-bundle.crt', 'C:/xampp/php/extras/ssl/cacert.pem'];
    foreach ($candidatos as $c) if ($c && is_file($c)) return $c;
    return null;
}

// Envía un correo de texto. Lanza una Exception con el motivo si no se puede enviar.
function enviar_correo($para, $asunto, $texto) {
    $cfg = config_correo();
    if (empty($cfg['activo'])) throw new Exception('El correo del sistema no está configurado (api/config_correo.php).');
    $seguridad = $cfg['seguridad'] ?? 'tls';
    $verificar = $cfg['verificar_certificado'] ?? true;
    $ssl = ['verify_peer' => $verificar, 'verify_peer_name' => $verificar];
    if ($ca = ca_certificados($cfg)) $ssl['cafile'] = $ca;
    $contexto = stream_context_create(['ssl' => $ssl]);
    $fp = @stream_socket_client(($seguridad === 'ssl' ? 'ssl://' : 'tcp://') . $cfg['host'] . ':' . (int)$cfg['puerto'], $codigo, $mensajeError, 15, STREAM_CLIENT_CONNECT, $contexto);
    if (!$fp) throw new Exception("No se pudo conectar con el servidor de correo ($mensajeError).");
    stream_set_timeout($fp, 15);

    // Lee la respuesta completa del servidor (puede venir en varias líneas: "250-..." y termina en "250 ...")
    $leer = function () use ($fp) {
        $respuesta = '';
        while (($linea = fgets($fp, 515)) !== false) { $respuesta .= $linea; if (isset($linea[3]) && $linea[3] === ' ') break; }
        return $respuesta;
    };
    // Envía un comando y comprueba que la respuesta empiece con el código esperado
    $comando = function ($texto, $esperado) use ($fp, $leer) {
        if ($texto !== null) fwrite($fp, $texto . "\r\n");
        $r = $leer();
        if (strpos($r, (string)$esperado) !== 0) throw new Exception('El servidor de correo respondió: ' . trim($r));
    };
    try {
        $comando(null, 220);
        $comando('EHLO localhost', 250);
        if ($seguridad === 'tls') {
            $comando('STARTTLS', 220);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new Exception('No se pudo activar la conexión segura (TLS). ' . (error_get_last()['message'] ?? '') . ' — Si dice «certificate verify failed», indica en config_correo.php el archivo de certificados (\'cafile\') o pon \'verificar_certificado\' => false solo para probar.');
            $comando('EHLO localhost', 250);
        }
        $comando('AUTH LOGIN', 334);
        $comando(base64_encode($cfg['usuario']), 334);
        $comando(base64_encode($cfg['clave']), 235);
        $comando('MAIL FROM:<' . $cfg['remitente'] . '>', 250);
        $comando('RCPT TO:<' . $para . '>', 250);
        $comando('DATA', 354);
        $cabeceras = 'From: =?UTF-8?B?' . base64_encode($cfg['nombre'] ?? 'Sistema') . '?= <' . $cfg['remitente'] . ">\r\nTo: <$para>\r\n"
                   . 'Subject: =?UTF-8?B?' . base64_encode($asunto) . "?=\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
        fwrite($fp, $cabeceras . chunk_split(base64_encode($texto)) . "\r\n.\r\n");
        $r = $leer();
        if (strpos($r, '250') !== 0) throw new Exception('El servidor de correo no aceptó el mensaje: ' . trim($r));
        fwrite($fp, "QUIT\r\n");
    } finally { fclose($fp); }
}

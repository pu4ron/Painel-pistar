<?php
require_once('config/version.php');
require_once('config/ircddblocal.php');
require_once('config/language.php');
$configs = array();
if ($configfile = fopen($gatewayConfigPath,'r')) {
        while ($line = fgets($configfile)) {
                list($key,$value) = preg_split('/=/',$line);
                $value = trim(str_replace('"','',$value));
                if ($key != 'ircddbPassword' && strlen($value) > 0)
                $configs[$key] = $value;
        }

}
$progname = basename($_SERVER['SCRIPT_FILENAME'],".php");
$rev=$version;
//$MYCALL=strtoupper($callsign);
$MYCALL=strtoupper($configs['gatewayCallsign']);

// Check if the config file exists
if (file_exists('/etc/pistar-css.ini')) {
	$piStarCssFile = '/etc/pistar-css.ini';
	if (fopen($piStarCssFile,'r')) { $piStarCss = parse_ini_file($piStarCssFile, true); }
	if ($piStarCss['BannerH1']['Enabled']) {
		$piStarCssBannerH1 = $piStarCss['BannerH1']['Text'];
	}
	if ($piStarCss['BannerExtText']['Enabled']) {
		$piStarCssBannerExtTxt = $piStarCss['BannerExtText']['Text'];
	}
}

//Load the Pi-Star Release file
$pistarReleaseConfig = '/etc/pistar-release';
$configPistarRelease = array();
$configPistarRelease = parse_ini_file($pistarReleaseConfig, true);
?>


<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pi-Star Dashboard</title>
    <link rel="stylesheet" href="styles.css">

    <style>
        /* Estilo para os botÃµes */
        .ws-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background-color: #dc3545;
            color: white;
            font-weight: bold;
            padding: 8px 16px;
            margin: 5px;
            border: none;
            border-radius: 25px;
            cursor: pointer;
            transition: 0.3s;
            font-size: 14px;
        }
        .ws-button:hover {
            background-color: #c82333;
        }
        .ws-button.playing {
            background-color: #28a745;
        }

        .speaker-icon {
            vertical-align: middle;
        }


    </style>














</head>
<body>
    <div class="container">
 
   </div>


<script>
    // ==============================
    // PCMPlayer - Reprodução de Áudio
    // ==============================
    function PCMPlayer(t) { this.init(t); }
    
    PCMPlayer.prototype.init = function (t) {
        this.option = Object.assign({}, { 
            encoding: "16bitInt", 
            channels: 1, 
            sampleRate: 8000, 
            flushingTime: 1000 
        }, t);
        
        this.samples = new Float32Array();
        this.flush = this.flush.bind(this);
        this.maxValue = this.getMaxValue();
        this.typedArray = this.getTypedArray();
        this.createContext();
    };

    PCMPlayer.prototype.getMaxValue = function () {
        return { 
            "8bitInt": 128, 
            "16bitInt": 32768, 
            "32bitInt": 2147483648, 
            "32bitFloat": 1 
        }[this.option.encoding];
    };

    PCMPlayer.prototype.getTypedArray = function () {
        return { 
            "8bitInt": Int8Array, 
            "16bitInt": Int16Array, 
            "32bitInt": Int32Array, 
            "32bitFloat": Float32Array 
        }[this.option.encoding];
    };

    PCMPlayer.prototype.createContext = function () {
        this.audioCtx = new (window.AudioContext || window.webkitAudioContext)();
        this.gainNode = this.audioCtx.createGain();
        this.gainNode.connect(this.audioCtx.destination);
        this.startTime = this.audioCtx.currentTime;
    };

    PCMPlayer.prototype.feed = function (t) {
        if (!this.isTypedArray(t)) return;
        t = this.getFormatedValue(t);
        let tmp = new Float32Array(this.samples.length + t.length);
        tmp.set(this.samples);
        tmp.set(t, this.samples.length);
        this.samples = tmp;
        
        // Mostra o TX somente se botão associado existir
        if (this.btn && typeof showTXIconForButton === "function") {
            showTXIconForButton(this.btn);
        }
    };

    PCMPlayer.prototype.getFormatedValue = function (t) {
        t = new this.typedArray(t.buffer);
        let out = new Float32Array(t.length);
        for (let i = 0; i < t.length; i++) 
            out[i] = t[i] / this.maxValue;
        return out;
    };

    PCMPlayer.prototype.isTypedArray = function (t) {
        return ArrayBuffer.isView(t);
    };

    PCMPlayer.prototype.play = function () {
        this.samples = new Float32Array();
        if (this.interval) clearInterval(this.interval);
        this.interval = setInterval(this.flush, this.option.flushingTime);
    };

    PCMPlayer.prototype.stop = function () {
        if (this.interval) clearInterval(this.interval);
        this.samples = new Float32Array();
    };

    PCMPlayer.prototype.destroy = function () {
        this.stop();
        this.audioCtx.close();
    };

    PCMPlayer.prototype.flush = function () {
        if (!this.samples.length) return;
        const ch = this.option.channels;
        const frameCount = this.samples.length / ch;
        const buffer = this.audioCtx.createBuffer(ch, frameCount, this.option.sampleRate);
        
        for (let chIdx = 0; chIdx < ch; chIdx++) {
            let channelData = buffer.getChannelData(chIdx);
            for (let i = 0; i < frameCount; i++) {
                channelData[i] = this.samples[i * ch + chIdx];
            }
        }
        
        let source = this.audioCtx.createBufferSource();
        source.buffer = buffer;
        source.connect(this.gainNode);
        source.start(this.startTime);
        this.startTime += buffer.duration;
        this.samples = new Float32Array();
    };

    // ==============================
    // DVSwitchPlayer - Controle WebSocket
    // ==============================
    function DVSwitchPlayer(ip, port, button) {
        this.ws = null;
        this.socketURL = "ws://" + ip + ":" + port;
        this.key = `ws-button-${ip}:${port}`;
        this.sampleRate = iOS() ? 32000 : 8000;
        this.needsUpsample = this.sampleRate !== 8000;
        this.btn = button;
        
        this.player = new PCMPlayer({
            encoding: "16bitInt",
            channels: 1,
            sampleRate: this.sampleRate,
            flushingTime: 2000
        });
        
        this.player.btn = this.btn;
        
        if (!this.btn.defaultBackgroundColor) {
            this.btn.defaultBackgroundColor = this.btn.style.backgroundColor;
        }
        
        const savedState = localStorage.getItem(this.key);
        if (savedState === "true") {
            this.btn.classList.add("playing");
            this.play();
        } else {
            this.stop();
        }
    }

    function playAudioToggle(ip, port, button) {
        if (!button.dvsp) {
            button.dvsp = new DVSwitchPlayer(ip, port, button);
        }
        
        const key = `ws-button-${ip}:${port}`;
        const currentState = localStorage.getItem(key) === "true";
        
        button.disabled = true; // Impede cliques múltiplos rápidos
        
        if (currentState) {
            button.dvsp.stop();
        } else {
            button.dvsp.play();
        }
        
        localStorage.setItem(key, !currentState);
        //setTimeout(() => button.disabled = false, 1000); // Reativa após breve pausa
        setTimeout(() => { button.disabled = false; }, 1000);
    }

    DVSwitchPlayer.prototype.play = function () {
        const r = this;

    // Se já existe uma conexão em andamento, encerra-a primeiro
    //if (this.ws && this.ws.readyState !== WebSocket.CLOSED) {
        //console.warn("Conexão existente detectada. Encerrando...");
        //this.stop(); // Garante que a conexão anterior seja fechada
        //return;
    //}

    if (this.ws && this.ws.readyState !== WebSocket.CLOSED) {
        console.warn("Conexão existente detectada. Encerrando...");
        this.stop(); // Garante que a conexão anterior seja fechada
        return;
    }

        this.btn.classList.add("playing");
        
        // Exibe o ícone TX
        const txIcon = this.btn.querySelector('.tx-icon');
        //if (txIcon) txIcon.style.display = "inline";
        
        this.ws = new WebSocket(this.socketURL);
        this.ws.binaryType = "arraybuffer";
        this.ws.closing = false;
        
        this.ws.addEventListener("open", function () {
            console.log("WebSocket conectado:", r.socketURL);
            localStorage.setItem(r.key, "true");
        });

        
        this.ws.addEventListener("message", function (t) {
            let e = new Uint8Array(t.data);
            
            if (!r.needsUpsample) {
                r.player.feed(e);
            } else {
                let n = r.player.option.sampleRate / 8000;
                let o = new Uint8Array(e.length * n);
                let a = 0;
                
                for (let i = 0; i < e.length; i += 2)
                    for (let s = 0; s < n; s++) 
                        o[a++] = e[i], o[a++] = e[i + 1];
                        
                r.player.feed(o);
            }

            // Mostra o ícone apenas quando dados são recebidos
            if (r.btn && typeof showTXIconForButton === "function") {
               showTXIconForButton(r.btn);
             }
        });
        
        this.player.play();
        
        this.ws.onclose = function () {
            if (!this.closing) {
                r.ws = null;
                r.btn.classList.remove("playing");
                const txIcon = r.btn.querySelector('.tx-icon');
                if (txIcon) txIcon.style.display = "none";
                localStorage.setItem(r.key, "false");
                setTimeout(() => r.play(), 5000);
            }
        };
    };

    DVSwitchPlayer.prototype.stop = function () {
        this.player.stop();
        
        if (this.ws) {
            this.ws.closing = true;
            this.ws.close();
            this.ws = null;
        }
        
        this.btn.classList.remove("playing");
        // Oculta o ícone TX
        const txIcon = this.btn.querySelector('.tx-icon');
        if (txIcon) txIcon.style.display = "none";
        localStorage.setItem(this.key, "false");
    };

    // ==============================
    // Função de Controle do Ícone TX
    // ==============================
    function showTXIconForButton(btn) {
        const txIcon = btn.querySelector('.tx-icon');
        if (!txIcon) return;
        
        txIcon.style.display = "inline"; // Mostra o ícone
        
        // Limpa timeout anterior, se existir
        if (btn.txTimeout) {
            clearTimeout(btn.txTimeout);
        }
        
        // Aguarda 5 segundos após última amostra para ocultar o ícone
        btn.txTimeout = setTimeout(() => {
            txIcon.style.display = "none";
        }, 1000);
    }

    // ==============================
    // Detecção de Dispositivo iOS
    // ==============================
    function iOS() {
        return ["iPad", "iPhone", "iPod"].includes(navigator.platform) ||
            (navigator.userAgent.includes("Mac") && "ontouchend" in document);
    }
</script>


</body>
</html>

<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN"
"http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" lang="en">
<head>
    <meta name="robots" content="index" />
    <meta name="robots" content="follow" />
    <meta name="language" content="English" />
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <?php echo "<meta name=\"generator\" content=\"$progname $rev\" />\n"; ?>
    <meta name="Author" content="Hans-J. Barthen (DL5DI), Kim Huebel (DG9VH) and Andy Taylor (MW0MWZ)" />
    <meta name="Description" content="Pi-Star Dashboard" />
    <meta name="KeyWords" content="MW0MWZ,MMDVMHost,ircDDBGateway,D-Star,ircDDB,Pi-Star,Blackwood,Wales,DL5DI,DG9VH" />
    <meta http-equiv="cache-control" content="max-age=0" />
    <meta http-equiv="cache-control" content="no-cache, no-store, must-revalidate" />
    <meta http-equiv="expires" content="0" />
    <meta http-equiv="pragma" content="no-cache" />
    <link rel="shortcut icon" href="images/favicon.ico" type="image/x-icon" />
    <link rel="stylesheet" type="text/css" href="css/nice-select.min.css?ver=<?php echo $configPistarRelease['Pi-Star']['Version']; ?>" />
    <title><?php echo "$MYCALL"." - ".$lang['digital_voice']." ".$lang['dashboard'];?></title>
<?php include_once "config/browserdetect.php"; ?>
    <script type="text/javascript" src="/jquery.min.js"></script>
    <script type="text/javascript" src="/functions.js"></script>
    <script type="text/javascript">
      $.ajaxSetup({ cache: false });
    </script>
</head>
<body>
<?php
if ( ($_SERVER["PHP_SELF"] == "/admin/index.php") && version_compare($configPistarRelease['Pi-Star']['Version'], "4.1", "<") && ($configPistarRelease['Pi-Star']['Hardware'] == "RPi") ) {
?>
<div>
  <table align="center" width="760px" style="margin: 0px 0px 10px 0px; width: 100%;">
    <tr>
    <td align="center" valign="top" style="background-color: #ffff90; color: #906000;">Alert: You are running an outdated version of Pi-Star, please upgrade.<br />
    New versions are available from the here: <a href="http://www.pistar.uk/downloads/" alt="Pi-Star Downloads">http://www.pistar.uk/downloads/</a>.</td>
    </tr>
  </table>
</div>
<?php }
if ( ($_SERVER["PHP_SELF"] == "/admin/index.php") && version_compare($configPistarRelease['Pi-Star']['Version'], "4.1.0", ">=") && version_compare($configPistarRelease['Pi-Star']['Version'], "4.1.10", "<") ) {
?>
<div>
  <table align="center" width="760px" style="margin: 0px 0px 10px 0px; width: 100%;">
    <tr>
    <td align="center" valign="top" style="background-color: #ffff90; color: #906000;">Alert: An upgrade to Pi-Star has been released, click here to upgrade now: <a href="/admin/expert/upgrade.php" alt="Upgrade Pi-Star">Upgrade Pi-Star</a>.</td>
    </tr>
  </table>
</div>
<?php }
if ( ($_SERVER["PHP_SELF"] == "/admin/index.php") && version_compare($configPistarRelease['Pi-Star']['Version'], "4.2.0", ">=") && version_compare($configPistarRelease['Pi-Star']['Version'], "4.2.3", "<") ) {
?>
<div>
  <table align="center" width="760px" style="margin: 0px 0px 10px 0px; width: 100%;">
    <tr>
    <td align="center" valign="top" style="background-color: #ffff90; color: #906000;">Alert: An upgrade to Pi-Star has been released, click here to upgrade now: <a href="/admin/expert/upgrade.php" alt="Upgrade Pi-Star">Upgrade Pi-Star</a>.</td>
    </tr>
  </table>
</div>
<?php }
if ( ($_SERVER["PHP_SELF"] == "/admin/index.php") && version_compare($configPistarRelease['Pi-Star']['Version'], "4.3.0", ">=") && version_compare($configPistarRelease['Pi-Star']['Version'], "4.3.4", "<") ) {
?>
<div>
  <table align="center" width="760px" style="margin: 0px 0px 10px 0px; width: 100%;">
    <tr>
    <td align="center" valign="top" style="background-color: #ffff90; color: #906000;">Alert: An upgrade to Pi-Star has been released, click here to upgrade now: <a href="/admin/expert/upgrade.php" alt="Upgrade Pi-Star">Upgrade Pi-Star</a>.</td>
    </tr>
  </table>
</div>
<?php } ?>
<div class="container">
<div class="header">
<div style="font-size: 8px; text-align: left; padding-left: 8px; float: left;">Hostname: <?php echo exec('cat /etc/hostname'); ?></div><div style="font-size: 8px; text-align: right; padding-right: 8px;">Pi-Star:<?php echo $configPistarRelease['Pi-Star']['Version']?> / <?php echo $lang['dashboard'].": ".$version; ?></div>






<h1>Pi-Star <?php echo $lang['digital_voice']." ".$lang['dashboard_for']." ".$MYCALL; ?></h1>
<?php if (isset($piStarCssBannerH1)) { echo "<h1>".$piStarCssBannerH1."</h1>"; } ?>
<?php if (isset($piStarCssBannerExtTxt)) { echo "<p style=\"text-align: center; color: #ffffff;\">".$piStarCssBannerExtTxt."</p>"; }?>

<!-- BotÃµes para controle dos canais WebSocket -->



<div style="margin: 15px; text-align: center; display: flex; flex-wrap: wrap; gap: 10px; justify-content: center;">

    <!-- BotÃµes existentes -->


    <button class="ws-button" id="btn1" onclick="playAudioToggle('pu4ron.duckdns.org', 8080, this)">
        <svg class="speaker-icon" viewBox="0 0 24 24" width="16" height="16" fill="currentColor" style="margin-right: 8px;">
            <path d="M3 9v6h4l5 5V4L7 9H3zm13.5 3c0-1.77-1.02-3.29-2.5-4.03v8.05c1.48-.73 2.5-2.25 2.5-4.02zM14 3.23v2.06c2.89.86 5 3.54 5 6.71s-2.11 5.85-5 6.71v2.06c4.01-.91 7-4.49 7-8.77s-2.99-7.86-7-8.77z"/>
        </svg>
        DSTAR
    <span class="tx-icon" style="display:none;">
        <img src="images/tx.gif" alt="Transmitindo" style="margin-left:8px; height:16px;">
    </span>
    </button>



    <button class="ws-button" id="btn2" onclick="playAudioToggle('pu4ron.duckdns.org', 8585, this)">
        <svg class="speaker-icon" viewBox="0 0 24 24" width="16" height="16" fill="currentColor" style="margin-right: 8px;">
            <path d="M3 9v6h4l5 5V4L7 9H3zm13.5 3c0-1.77-1.02-3.29-2.5-4.03v8.05c1.48-.73 2.5-2.25 2.5-4.02zM14 3.23v2.06c2.89.86 5 3.54 5 6.71s-2.11 5.85-5 6.71v2.06c4.01-.91 7-4.49 7-8.77s-2.99-7.86-7-8.77z"/>
        </svg>
        FM

    <span class="tx-icon" style="display:none;">
        <img src="images/tx.gif" alt="Transmitindo" style="margin-left:8px; height:16px;">
    </span>
    </button>



    <button class="ws-button" id="btn3" onclick="playAudioToggle('aprs.com.br', 8081, this)">
        <svg class="speaker-icon" viewBox="0 0 24 24" width="16" height="16" fill="currentColor" style="margin-right: 8px;">
            <path d="M3 9v6h4l5 5V4L7 9H3zm13.5 3c0-1.77-1.02-3.29-2.5-4.03v8.05c1.48-.73 2.5-2.25 2.5-4.02zM14 3.23v2.06c2.89.86 5 3.54 5 6.71s-2.11 5.85-5 6.71v2.06c4.01-.91 7-4.49 7-8.77s-2.99-7.86-7-8.77z"/>
        </svg>
        YSF
    <span class="tx-icon" style="display:none;">
        <img src="images/tx.gif" alt="Transmitindo" style="margin-left:8px; height:16px;">
    </span>
    </button>


    <button class="ws-button" id="btn4" onclick="playAudioToggle('pu4ron.duckdns.org', 8586, this)">
        <svg class="speaker-icon" viewBox="0 0 24 24" width="16" height="16" fill="currentColor" style="margin-right: 8px;">
            <path d="M3 9v6h4l5 5V4L7 9H3zm13.5 3c0-1.77-1.02-3.29-2.5-4.03v8.05c1.48-.73 2.5-2.25 2.5-4.02zM14 3.23v2.06c2.89.86 5 3.54 5 6.71s-2.11 5.85-5 6.71v2.06c4.01-.91 7-4.49 7-8.77s-2.99-7.86-7-8.77z"/>
        </svg>
        BM
    <span class="tx-icon" style="display:none;">
        <img src="images/tx.gif" alt="Transmitindo" style="margin-left:8px; height:16px;">
    </span>
    </button>


    <button class="ws-button" id="btn5" onclick="playAudioToggle('pu4ron.duckdns.org', 8587, this)">
        <svg class="speaker-icon" viewBox="0 0 24 24" width="16" height="16" fill="currentColor" style="margin-right: 8px;">
            <path d="M3 9v6h4l5 5V4L7 9H3zm13.5 3c0-1.77-1.02-3.29-2.5-4.03v8.05c1.48-.73 2.5-2.25 2.5-4.02zM14 3.23v2.06c2.89.86 5 3.54 5 6.71s-2.11 5.85-5 6.71v2.06c4.01-.91 7-4.49 7-8.77s-2.99-7.86-7-8.77z"/>
        </svg>
        DMR+
    <span class="tx-icon" style="display:none;">
        <img src="images/tx.gif" alt="Transmitindo" style="margin-left:8px; height:16px;">
    </span>
    </button>





<!-- Caixas de comandos para DSTAR, DMR+ e BM -->
<!-- Caixas de comandos independentes -->
<div style="margin: 2px; text-align: center;">

    <div style="display: flex; justify-content: center; gap: 15px; flex-wrap: wrap;">

        <!-- DSTAR -->
        <div style="text-align: left;">
            <label style="font-weight: bold;">DSTAR:</label>
            <div style="display: flex; gap: 5px; margin-top: 5px;">
                 <input type="text" id="dstarValue" placeholder="REF:" style="width: 120px; padding: 4px;">
                 <button class="ws-button" onclick="sendCommand('DSTAR', 'dstarValue')" style="background-color: #17a2b8; padding: 4px 8px;">Enviar</button>
            </div>
        </div>

        <!-- BM -->
        <div style="text-align: left;">
            <label style="font-weight: bold;">BM:</label>
            <div style="display: flex; gap: 5px; margin-top: 5px;">
                <input type="text" id="bmValue"  placeholder="TG:" style="width: 120px; padding: 4px;">
                <button class="ws-button" onclick="sendCommand('BM', 'bmValue')" style="background-color: #17a2b8; padding: 4px 8px;">Enviar</button>
            </div>
        </div>
    </div>
    <div id="commandResponseBox" style="margin-top: 10px; font-size: 14px; color: #28a745;"></div>
</div> 

        <!-- DMR+ -->
        <div style="text-align: left;">
            <label style="font-weight: bold;">DMR+:</label>
            <div style="display: flex; gap: 5px; margin-top: 5px;">
                 <input type="text" id="dmrplusValue" placeholder="TG:" style="width: 120px; padding: 4px;">
                 <button class="ws-button" onclick="sendCommand('DMRPlus', 'dmrplusValue')" style="background-color: #17a2b8; padding: 4px 8px;">Enviar</button>            </div>
           </div>


<!-- 
<input type="text" id="bmValue" placeholder="Ex: 456.78" style="width: 120px; padding: 4px;">
<button class="ws-button" onclick="sendCommand('BM', 'bmValue')" style="background-color: #ffc107; padding: 4px 8px;">Enviar</button>
-->


<p style="padding-right: 5px; text-align: right; color: #ffffff;">
 <a href="/" style="color: #ffffff;"><?php echo $lang['dashboard'];?></a> |
 <a href="/admin/" style="color: #ffffff;"><?php echo $lang['admin'];?></a> |












<?php if ($_SERVER["PHP_SELF"] == "/admin/index.php") {
  echo ' <a href="/admin/live_modem_log.php" style="color: #ffffff;">'.$lang['live_logs'].'</a> |'."\n";
  echo ' <a href="/admin/power.php" style="color: #ffffff;">'.$lang['power'].'</a> |'."\n";
  echo ' <a href="/admin/update.php" style="color: #ffffff;">'.$lang['update'].'</a> |'."\n";
  } ?>
 <a href="/admin/configure.php" style="color: #ffffff;"><?php echo $lang['configuration'];?></a>
</p>
</div>

<?php
// Output some default features
if ($_SERVER["PHP_SELF"] == "/admin/index.php") {
	echo '<div class="contentwide">'."\n";
	echo '<script type="text/javascript">'."\n";
	echo 'function reloadSysInfo(){'."\n";
	echo '  $("#sysInfo").load("/dstarrepeater/system.php",function(){ setTimeout(reloadSysInfo,15000) });'."\n";
	echo '}'."\n";
	echo 'setTimeout(reloadSysInfo,15000);'."\n";
	echo '$(window).trigger(\'resize\');'."\n";
	echo '</script>'."\n";
	echo '<div id="sysInfo">'."\n";
	include 'dstarrepeater/system.php';				// Basic System Info
	echo '</div>'."\n";
	echo '</div>'."\n";
	}
// First lets figure out if we are in MMDVMHost mode, or dstarrepeater mode;
if (file_exists('/etc/dstar-radio.mmdvmhost')) {
	include 'config/config.php';					// MMDVMDash Config
	include_once 'mmdvmhost/tools.php';				// MMDVMDash Tools

	function getMMDVMConfigFileContent() {
		// loads /etc/mmdvmhost into array for further use
		$conf = array();
		if ($configs = @fopen('/etc/mmdvmhost', 'r')) {
			while ($config = fgets($configs)) {
				array_push($conf, trim ( $config, " \t\n\r\0\x0B"));
			}
			fclose($configs);
		}
		return $conf;
	}
	$mmdvmconfigfile = getMMDVMConfigFileContent();

	echo '<div class="nav">'."\n";					// Start the Side Menu
	echo '<script type="text/javascript">'."\n";
	echo 'function reloadRepeaterInfo(){'."\n";
	echo '  $("#repeaterInfo").load("/mmdvmhost/repeaterinfo.php",function(){ setTimeout(reloadRepeaterInfo,1000) });'."\n";
	echo '}'."\n";
	echo 'setTimeout(reloadRepeaterInfo,1000);'."\n";
	echo '$(window).trigger(\'resize\');'."\n";
	echo '</script>'."\n";
	echo '<div id="repeaterInfo">'."\n";
	include 'mmdvmhost/repeaterinfo.php';				// MMDVMDash Repeater Info
	echo '</div>'."\n";
	echo '</div>'."\n";

	echo '<div class="content">'."\n";

	$testMMDVModeDSTARnet = getConfigItem("D-Star Network", "Enable", $mmdvmconfigs);
        if ( $testMMDVModeDSTARnet == 1 ) {				// If D-Star network is enabled, add these extra features.

	if ($_SERVER["PHP_SELF"] == "/admin/index.php") { 		// Admin Only Option
		echo '<script type="text/javascript">'."\n";
		echo 'function reloadrefLinks(){'."\n";
		echo '  $("#refLinks").load("/dstarrepeater/active_reflector_links.php",function(){ setTimeout(reloadrefLinks,15000) });'."\n";
		echo '}'."\n";
		echo 'setTimeout(reloadrefLinks,15000);'."\n";
		echo '$(window).trigger(\'resize\');'."\n";
		echo '</script>'."\n";
		echo '<div id="refLinks">'."\n";
		include 'dstarrepeater/active_reflector_links.php';	// dstarrepeater gateway config
	        echo '</div>'."\n";
	        echo '<br />'."\n";

		include 'dstarrepeater/link_manager.php';		// D-Star Link Manager
		echo "<br />\n";
		}

        echo '<script type="text/javascript">'."\n";
        echo 'function reloadcssConnections(){'."\n";
        echo '  $("#cssConnects").load("/dstarrepeater/css_connections.php",function(){ setTimeout(reloadcssConnections,15000) });'."\n";
        echo '}'."\n";
        echo 'setTimeout(reloadcssConnections,15000);'."\n";
	echo '$(window).trigger(\'resize\');'."\n";
        echo '</script>'."\n";
        echo '<div id="cssConnects">'."\n";
	include 'dstarrepeater/css_connections.php';			// dstarrepeater gateway config
	echo '</div>'."\n";
	}

	if ($_SERVER["PHP_SELF"] == "/admin/index.php") { 		// Admin Only Option
		echo '<script type="text/javascript">'."\n";
        	echo 'function reloadbmConnections(){'."\n";
        	echo '  $("#bmConnects").load("/mmdvmhost/bm_links.php",function(){ setTimeout(reloadbmConnections,180000) });'."\n";
        	echo '}'."\n";
        	echo 'setTimeout(reloadbmConnections,180000);'."\n";
		echo '$(window).trigger(\'resize\');'."\n";
        	echo '</script>'."\n";
        	echo '<div id="bmConnects">'."\n";
		include 'mmdvmhost/bm_links.php';                       // BM Links
		echo '</div>'."\n";
	}
	if ($_SERVER["PHP_SELF"] == "/admin/index.php") {               // Admin Only Options
                include 'mmdvmhost/bm_manager.php';                     // BM DMR Link Manager
        }
	if ($_SERVER["PHP_SELF"] == "/admin/index.php") { 		// Admin Only Option
		echo '<script type="text/javascript">'."\n";
        	echo 'function reloadtgifConnections(){'."\n";
        	echo '  $("#tgifConnects").load("/mmdvmhost/tgif_links.php",function(){ setTimeout(reloadtgifConnections,180000) });'."\n";
        	echo '}'."\n";
        	echo 'setTimeout(reloadtgifConnections,180000);'."\n";
		echo '$(window).trigger(\'resize\');'."\n";
        	echo '</script>'."\n";
        	echo '<div id="tgifConnects">'."\n";
		include 'mmdvmhost/tgif_links.php';			// TGIF Links
		echo '</div>'."\n";
	}
	if ($_SERVER["PHP_SELF"] == "/admin/index.php") {               // Admin Only Options
                include 'mmdvmhost/tgif_manager.php';			// TGIF DMR Link Manager
        }
	$testMMDVModeYSFnet = getConfigItem("System Fusion Network", "Enable", $mmdvmconfigs);
        if ( $testMMDVModeYSFnet == 1 ) {				// If YSF network is enabled, add these extra features.
		if ($_SERVER["PHP_SELF"] == "/admin/index.php") { 	// Admin Only Option
			include 'mmdvmhost/ysf_manager.php';		// YSF Links
		}
	}
	$testMMDVModeP25net = getConfigItem("P25 Network", "Enable", $mmdvmconfigs);
        if ( $testMMDVModeP25net == 1 ) {				// If P25 network is enabled, add these extra features.
		if ($_SERVER["PHP_SELF"] == "/admin/index.php") { 	// Admin Only Option
			include 'mmdvmhost/p25_manager.php';		// P25 Links
		}
	}
	$testMMDVModeNXDNnet = getConfigItem("NXDN Network", "Enable", $mmdvmconfigs);
        if ( $testMMDVModeNXDNnet == 1 ) {				// If NXDN network is enabled, add these extra features.
		if ($_SERVER["PHP_SELF"] == "/admin/index.php") { 	// Admin Only Option
			include 'mmdvmhost/nxdn_manager.php';		// NXDN Links
		}
	}
	$testMMDVModeM17net = getConfigItem("M17 Network", "Enable", $mmdvmconfigs);
        if ( $testMMDVModeM17net == 1 ) {				// If NXDN network is enabled, add these extra features.
		if ($_SERVER["PHP_SELF"] == "/admin/index.php") { 	// Admin Only Option
			include 'mmdvmhost/m17_manager.php';		// M17 Links
		}
	}
	echo '<script type="text/javascript">'."\n";
	echo 'function reloadLocalTx(){'."\n";
	echo '  $("#localTxs").load("/mmdvmhost/localtx.php",function(){ setTimeout(reloadLocalTx,1500) });'."\n";
	echo '}'."\n";
	echo 'setTimeout(reloadLocalTx,1500);'."\n";
	echo 'function reloadLastHerd(){'."\n";
	echo '  $("#lastHerd").load("/mmdvmhost/lh.php",function(){ setTimeout(reloadLastHerd,1500) });'."\n";
	echo '}'."\n";
	echo 'setTimeout(reloadLastHerd,1500);'."\n";
	echo '$(window).trigger(\'resize\');'."\n";
	echo '</script>'."\n";
	echo '<div id="lastHerd">'."\n";
	include 'mmdvmhost/lh.php';					// MMDVMDash Last Herd
	echo '</div>'."\n";
	echo "<br />\n";
	echo '<div id="localTxs">'."\n";
	include 'mmdvmhost/localtx.php';				// MMDVMDash Local Trasmissions
	echo '</div>'."\n";
	
	// If POCSAG is enabled, show the information pannel
	$testMMDVModePOCSAG = getConfigItem("POCSAG Network", "Enable", $mmdvmconfigfile);
	if ( $testMMDVModePOCSAG == 1 ) {
		echo '<script type="text/javascript">'."\n";
		echo 'function reloadPages(){'."\n";
		echo '  $("#Pages").load("/mmdvmhost/pages.php",function(){ setTimeout(reloadPages,5000) });'."\n";
		echo '}'."\n";
		echo 'setTimeout(reloadPages,5000);'."\n";
		echo '$(window).trigger(\'resize\');'."\n";
		echo '</script>'."\n";
		echo "<br />\n";
		echo '<div id="Pages">'."\n";
		include 'mmdvmhost/pages.php';				// POCSAG Messages
		echo '</div>'."\n";
	}

} elseif (file_exists('/etc/dstar-radio.dstarrepeater')) {
        echo '<div class="contentwide">'."\n";
	include 'dstarrepeater/gateway_software_config.php';		// dstarrepeater gateway config
	echo '<script type="text/javascript">'."\n";
	echo 'function reloadrefLinks(){'."\n";
	echo '  $("#refLinks").load("/dstarrepeater/active_reflector_links.php",function(){ setTimeout(reloadrefLinks,15000) });'."\n";
	echo '}'."\n";
	echo 'setTimeout(reloadrefLinks,15000);'."\n";
	echo '$(window).trigger(\'resize\');'."\n";
	echo '</script>'."\n";
        echo '<br />'."\n";
	echo '<div id="refLinks">'."\n";
	include 'dstarrepeater/active_reflector_links.php';		// dstarrepeater gateway config
        echo '</div>'."\n";
        echo '<br />'."\n";
	if ($_SERVER["PHP_SELF"] == "/admin/index.php") {		// Admin Only Options
		include 'dstarrepeater/link_manager.php';		// D-Star Link Manager
		echo "<br />\n";
		}

	echo '<script type="text/javascript">'."\n";
        echo 'function reloadcssConnections(){'."\n";
        echo '  $("#cssConnects").load("/dstarrepeater/css_connections.php",function(){ setTimeout(reloadcssConnections,15000) });'."\n";
        echo '}'."\n";
        echo 'setTimeout(reloadcssConnections,15000);'."\n";
	echo '$(window).trigger(\'resize\');'."\n";
        echo '</script>'."\n";
        echo '<div id="cssConnects">'."\n";
	include 'dstarrepeater/css_connections.php';			// dstarrepeater gateway config
	echo '</div>'."\n";

	echo '<script type="text/javascript">'."\n";
	echo 'function reloadLocalTx(){'."\n";
	echo '  $("#localTx").load("/dstarrepeater/local_tx.php",function(){ setTimeout(reloadLocalTx,3000) });'."\n";
	echo '}'."\n";
	echo 'setTimeout(reloadLocalTx,3000);'."\n";
	echo 'function reloadLastHerd(){'."\n";
	echo '  $("#lh").load("/dstarrepeater/last_herd.php",function(){ setTimeout(reloadLastHerd,3000) });'."\n";
	echo '}'."\n";
	echo 'setTimeout(reloadLastHerd,3000);'."\n";
	echo '$(window).trigger(\'resize\');'."\n";
	echo '</script>'."\n";
	echo '<div id="lh">'."\n";
	include 'dstarrepeater/last_herd.php';				//dstarrepeater Last Herd
        echo '</div>'."\n";
	echo "<br />\n";
	echo '<div id="localTx">'."\n";
	include 'dstarrepeater/local_tx.php';				//dstarrepeater Local Transmissions
        echo '</div>'."\n";
        echo '<br />'."\n";

} else {
	echo '<div class="contentwide">'."\n";
	//We dont know what mode we are in - fail...
	echo "<H1>No Mode Defined...</H1>\n";
	echo "<p>I don't know what mode I am in, you probably just need to configure me.</p>\n";
	echo "<p>You will be re-directed to the configuration portal in 10 secs</p>\n";
	echo "<p>In the meantime, you might want to register on the support<br />\n";
	echo "page here: <a href=\"https://www.facebook.com/groups/pistarusergroup/\" target=\"_new\">https://www.facebook.com/groups/pistarusergroup/</a><br />\n";
	echo "or the Support forum here: <a href=\"https://forum.pistar.uk/\" target=\"_new\">https://forum.pistar.uk/</a></p>\n";
	echo '<script type="text/javascript">setTimeout(function() { window.location="/admin/configure.php";},10000);</script>'."\n";
}
?>
</div>

<div class="footer">
Pi-Star / Pi-Star Dashboard, &copy; Andy Taylor (MW0MWZ) 2014-<?php echo date("Y"); ?>.<br />
ircDDBGateway Dashboard by Hans-J. Barthen (DL5DI),<br />
MMDVMDash developed by Kim Huebel (DG9VH), <br />
Need help? Click <a style="color: #ffffff;" href="https://www.facebook.com/groups/pistarusergroup/" target="_new">here for the Facebook Group</a><br />
or Click <a style="color: #ffffff;" href="https://forum.pistar.uk/" target="_new">here to join the Support Forum</a><br />	
Get your copy of Pi-Star from <a style="color: #ffffff;" href="http://www.pistar.uk/downloads/" target="_new">here</a>.<br />
</div>

</div>









<script type="text/javascript">

function sendCommand(mode, inputId) {
    const responseDiv = document.getElementById("commandResponseBox");
    responseDiv.style.color = "#28a745";
    //responseDiv.textContent = `Enviando comando para ${mode}...`;

    // Captura o campo de entrada pelo ID
    const valueInput = document.getElementById(inputId);
    
    // Validação
    if (!valueInput || !mode) {
        responseDiv.style.color = "#dc3545";
        responseDiv.textContent = "Campo ou modo ausente.";
        return;
    }

    // Captura o valor digitado
    const value = valueInput.value.trim();

    if (!value) {
        responseDiv.style.color = "#dc3545";
        responseDiv.textContent = "Por favor, digite um valor.";
        return;
    }

    // Envia via fetch
    fetch("/execute_tune.php", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded"
        },
        body: `value=${encodeURIComponent(value)}&mode=${encodeURIComponent(mode)}`
    })
    .then(response => {
        if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);
        return response.text();
    })


.then(data => {
    // Define o texto e estilos para centralizar
    responseDiv.textContent = `((( Comando enviado para ${mode} )))`;
    responseDiv.style.textAlign = 'center';
    responseDiv.style.position = 'absolute';
    responseDiv.style.top = '36%';
    responseDiv.style.left = '30%';
    responseDiv.style.transform = 'translate(-50%, -50%)';
    responseDiv.style.paddingBottom = '40px'; // Espaço abaixo da mensagem


    // Define um temporizador para apagar a mensagem após 5 segundos
    setTimeout(() => {
        responseDiv.textContent = ''; // Limpa o texto
    }, 5000); // 5000 milissegundos = 5 segundos
})



    .catch(error => {
        responseDiv.style.color = "#dc3545";
        //responseDiv.textContent = `Erro ao executar comando para ${mode}: ${error.message}`;
    });
}

</script>

</body>
<script type="text/javascript" src="/nice-select.min.js"></script>
<script type="text/javascript">
    var selectize = document.querySelectorAll('select')
    var options = {searchable: true};
    selectize.forEach(function(select){
        if( select.length > 30 && null === select.onchange ) {
            select.classList.add("small", "selectize");
            tabletd = select.closest('td');
            tabletd.style.cssText = 'overflow-x:unset';
            NiceSelect.bind(select, options);
        }
    });
</script>
</html>


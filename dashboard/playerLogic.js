// Função para verificar se o dispositivo é iOS
function iOS() {
    return ["iPad Simulator", "iPhone Simulator", "iPod Simulator", "iPad", "iPhone", "iPod"].includes(navigator.platform) ||
        navigator.userAgent.includes("Mac") && "ontouchend" in document;
}

// Classe PCMPlayer
function PCMPlayer(t) { this.init(t); }
PCMPlayer.prototype.init = function (t) {
    this.option = Object.assign({}, { encoding: "16bitInt", channels: 1, sampleRate: 8000, flushingTime: 1000 }, t),
        this.samples = new Float32Array,
        this.flush = this.flush.bind(this),
        this.interval = setInterval(this.flush, this.option.flushingTime),
        this.maxValue = this.getMaxValue(),
        this.typedArray = this.getTypedArray(),
        this.createContext();
};
PCMPlayer.prototype.getMaxValue = function () {
    var t = { "8bitInt": 128, "16bitInt": 32768, "32bitInt": 2147483648, "32bitFloat": 1 };
    return t[this.option.encoding] ? t[this.option.encoding] : t["16bitInt"];
};
PCMPlayer.prototype.getTypedArray = function () {
    var t = { "8bitInt": Int8Array, "16bitInt": Int16Array, "32bitInt": Int32Array, "32bitFloat": Float32Array };
    return t[this.option.encoding] ? t[this.option.encoding] : t["16bitInt"];
};
PCMPlayer.prototype.createContext = function () {
    this.audioCtx = new (window.AudioContext || window.webkitAudioContext),
        this.gainNode = this.audioCtx.createGain(),
        this.gainNode.gain.value = 1,
        this.gainNode.connect(this.audioCtx.destination),
        this.startTime = this.audioCtx.currentTime;
};
PCMPlayer.prototype.isTypedArray = function (t) {
    return t.byteLength && t.buffer && t.buffer.constructor == ArrayBuffer;
};
PCMPlayer.prototype.feed = function (t) {
    var i;
    this.isTypedArray(t) && (t = this.getFormatedValue(t),
        (i = new Float32Array(this.samples.length + t.length)).set(this.samples, 0),
        i.set(t, this.samples.length),
        this.samples = i);
};
PCMPlayer.prototype.getFormatedValue = function (t) {
    for (var t = new this.typedArray(t.buffer), i = new Float32Array(t.length), e = 0; e < t.length; e++) i[e] = t[e] / this.maxValue;
    return i;
};
PCMPlayer.prototype.volume = function (t) {
    this.gainNode.gain.value = t;
};
PCMPlayer.prototype.stop = function () {
    this.interval && clearInterval(this.interval), this.samples = null;
};
PCMPlayer.prototype.play = function () {
    this.samples = new Float32Array, this.interval = setInterval(this.flush, this.option.flushingTime);
};
PCMPlayer.prototype.destroy = function () {
    this.stop(), this.audioCtx.close(), this.audioCtx = null;
};
PCMPlayer.prototype.flush = function () {
    if (this.samples.length) {
        for (var t, i, e, n, s = this.audioCtx.createBufferSource(), o = this.samples.length / this.option.channels, a = this.audioCtx.createBuffer(this.option.channels, o, this.option.sampleRate), r = 0; r < this.option.channels; r++)
            for (t = a.getChannelData(r), i = r, n = 50, e = 0; e < o; e++) t[e] = this.samples[i], e < 50 && (t[e] = t[e] * e / 50), o - 51 <= e && (t[e] = t[e] * n-- / 50), i += this.option.channels;
        this.startTime < this.audioCtx.currentTime && (this.startTime = this.audioCtx.currentTime),
            s.buffer = a,
            s.connect(this.gainNode),
            s.start(this.startTime),
            this.startTime += a.duration,
            this.samples = new Float32Array;
    }
};

// Classe DVSwitchPlayer
function DVSwitchPlayer(t, i) {
    this.ws = null,
        this.socketURL = window.location.protocol === "http:" ? "ws://" + t.ip + ":" + t.port : "wss://" + t.ip + ":" + t.port,
        console.log("WebSocket URL:", this.socketURL),
        this.sampleRate = iOS() ? 32000 : 8000,
        this.player = new PCMPlayer({ encoding: "16bitInt", channels: 1, sampleRate: this.sampleRate, flushingTime: 2000 }),
        this.btn = i,
        this.btnDefault = i.style.backgroundColor,
        this.isActive = false, // Estado do botão (ligado/desligado)
        this.isPlayingAudio = false, // Estado de reprodução de áudio
        this.originalContent = i.innerHTML, // Salva o conteúdo original do botão
        this.currentContent = "label", // Rastreia o conteúdo atual do botão ("label" ou "gif")
        this.stop();
}
DVSwitchPlayer.prototype.play = function () {
    const self = this;

    // Inicia WebSocket
    this.ws = new WebSocket(this.socketURL);
    this.ws.binaryType = "arraybuffer";
    this.ws.closing = false;

    let lastAudioTime = Date.now(); // Última vez que áudio foi recebido

    this.ws.addEventListener("error", function (error) {
        console.error("WebSocket Error:", error);
        self.ws.close();
    });

    this.ws.addEventListener("open", function () {
        console.log("WebSocket Connection Opened:", self.socketURL);

        setTimeout(() => {
            if (!self.isPlayingAudio) {
                console.warn("Nenhum Audio detectado apos a conexao.");
                self.ws.close();
            }
        }, 5000);
    });

    this.ws.addEventListener("message", function (t) {
        const data = new Uint8Array(t.data);

        if (data.length > 0) {
            self.isPlayingAudio = true;
            lastAudioTime = Date.now(); // Atualiza o tempo do último áudio recebido

            // Altera o estado visual do botão para "tocando"
            self.btn.classList.add("playing");
            self.btn.classList.remove("active");
            self.btn.style.backgroundColor = "#4caf50";

            // Substitui o conteúdo do botão pela imagem GIF (se ainda não estiver exibindo)
            if (self.currentContent !== "gif") {
                self.btn.innerHTML = `<img src="images/tx.gif" alt="Transmitting" class="gif">`;
                self.currentContent = "gif"; // Atualiza o estado do conteúdo
            }

            if (8000 == self.sampleRate) self.player.feed(data);
            else {
                const n = self.player.option.sampleRate / 8000,
                    o = new Uint8Array(data.length * n),
                    a = 0;
                for (let i = 0; i < data.length; i += 2)
                    for (let s = 0; s < n; s++) o[a++] = data[i], o[a++] = data[i + 1];
                self.player.feed(o);
            }
        }
    });

    this.ws.onclose = function () {
        console.log("WebSocket Connection Closed:", self.socketURL);
        this.closing || (
            self.ws = null,
            setTimeout(function () { self.play(); }, 5000)
        );
    };

    // Monitora a ausência de áudio
    setInterval(() => {
        if (self.isPlayingAudio && Date.now() - lastAudioTime > 5000) {
            console.log("Áudio parou de ser transmitido.");
            self.isPlayingAudio = false;

            // Altera o estado visual do botão para "ativo" ou "inativo"
            if (self.isActive) {
                self.btn.classList.add("active");
                self.btn.classList.remove("playing");
                self.btn.style.backgroundColor = "#C1493C";   //"#e6090d";
            } else {
                self.btn.classList.remove("active", "playing");
                self.btn.style.backgroundColor = self.btnDefault;
            }

            // Restaura o conteúdo original do botão (se ainda não estiver exibindo o label)
            if (self.currentContent !== "label") {
                self.btn.innerHTML = self.originalContent; // Restaura o conteúdo original
                self.currentContent = "label"; // Atualiza o estado do conteúdo
            }
        }
    }, 5000); // Aumentamos o intervalo para 2000ms (2 segundos)

    this.player.play();
};
DVSwitchPlayer.prototype.stop = function () {
    this.player.stop(),
        this.isPlaying() && (this.ws.closing = true, this.ws.close(), this.ws = null);
};
DVSwitchPlayer.prototype.isPlaying = function () {
    return null != this.ws;
};

// Função para criar botões dinamicamente
export function createButtons(audioSources) {
    const container = document.getElementById("buttons-container");
    audioSources.forEach(source => {
        const button = document.createElement("button");
        button.className = "play-button";
        button.innerHTML = `<img src="images/speaker.png" alt="Speaker Icon"> ${source.label}`;
        const player = new DVSwitchPlayer(source, button);

        container.appendChild(button);

        button.onclick = () => playAudioToggle(player, button);
    });
}

// Função para alternar entre play e stop
function playAudioToggle(playerInstance, button) {
    if (playerInstance.isActive) {
        // Desativa o botão
        playerInstance.stop();
        playerInstance.isActive = false;
        playerInstance.isPlayingAudio = false;
        button.classList.remove("active", "playing");
        button.style.backgroundColor = "#0B2F3A";
        button.innerHTML = playerInstance.originalContent; // Restaura o conteúdo original
        playerInstance.currentContent = "label"; // Atualiza o estado do conteúdo
    } else {
        // Ativa o botão
        playerInstance.play();
        playerInstance.isActive = true;
        button.classList.add("active");
        button.classList.remove("playing");
        button.style.backgroundColor = "#C1493C"; //"#e6090d";
    }
}
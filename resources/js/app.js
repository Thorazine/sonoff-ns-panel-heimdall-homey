let audioCtx = null;

function initAudio() {
    const Ctx = window.AudioContext || window.webkitAudioContext;
    if (!Ctx) return null;

    if (!audioCtx) {
        audioCtx = new Ctx();
    }
    if (audioCtx.state === 'suspended') {
        audioCtx.resume();
    }
    return audioCtx;
}

export const kioskAudio = {
    beep() {
        const ctx = initAudio();
        if (!ctx) return;

        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = 'sine';
        osc.frequency.setValueAtTime(800, ctx.currentTime);
        gain.gain.setValueAtTime(0.1, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.1);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + 0.1);
    },

    armed() {
        const ctx = initAudio();
        if (!ctx) return;

        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = 'square';
        osc.frequency.setValueAtTime(400, ctx.currentTime);
        osc.frequency.setValueAtTime(600, ctx.currentTime + 0.2);
        gain.gain.setValueAtTime(0.1, ctx.currentTime);
        gain.gain.linearRampToValueAtTime(0.1, ctx.currentTime + 0.4);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.6);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + 0.6);
    },

    urgentBeep() {
        const ctx = initAudio();
        if (!ctx) return;

        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = 'sawtooth';
        osc.frequency.setValueAtTime(1000, ctx.currentTime);
        gain.gain.setValueAtTime(0.3, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.15);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + 0.15);
    },

    error() {
        const ctx = initAudio();
        if (!ctx) return;

        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = 'sawtooth';
        osc.frequency.setValueAtTime(150, ctx.currentTime);
        osc.frequency.setValueAtTime(100, ctx.currentTime + 0.2);
        gain.gain.setValueAtTime(0.2, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.4);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + 0.4);
    },

    disarmed() {
        const ctx = initAudio();
        if (!ctx) return;

        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = 'sine';
        osc.frequency.setValueAtTime(600, ctx.currentTime);
        osc.frequency.setValueAtTime(800, ctx.currentTime + 0.15);
        gain.gain.setValueAtTime(0.1, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.4);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + 0.4);
    },

    doorbell() {
        const ctx = initAudio();
        if (!ctx) return;

        const playNote = (freq, startOffset, duration) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.setValueAtTime(freq, ctx.currentTime + startOffset);
            gain.gain.setValueAtTime(0.22, ctx.currentTime + startOffset);
            gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + startOffset + duration);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(ctx.currentTime + startOffset);
            osc.stop(ctx.currentTime + startOffset + duration);
        };

        playNote(659.25, 0, 0.45);
        playNote(523.25, 0.35, 0.65);
    },
};

window.kioskAudio = kioskAudio;

window.addEventListener('kiosk-sound', (event) => {
    const sound = event.detail?.type;
    if (sound && typeof kioskAudio[sound] === 'function') {
        kioskAudio[sound]();
    }
});

export function bindDialogLightDismissFallback(dialog) {
    if (!dialog || dialog.dataset.lightDismissBound === 'true') return;
    dialog.dataset.lightDismissBound = 'true';

    dialog.addEventListener('close', () => {
        dialog.returnValue = '';
    });

    if (typeof HTMLDialogElement !== 'undefined' && !('closedBy' in HTMLDialogElement.prototype)) {
        const outside = (e) => {
            const r = dialog.getBoundingClientRect();
            if (r.width === 0 && r.height === 0) return false;
            return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
        };

        let pressedOutside = false;
        dialog.addEventListener('pointerdown', (e) => {
            if (e.target === dialog) {
                pressedOutside = outside(e);
            } else {
                pressedOutside = false;
            }
        });
        dialog.addEventListener('pointerup', (e) => {
            if (pressedOutside && e.target === dialog && outside(e)) {
                dialog.close();
            }
            pressedOutside = false;
        });
    }
}

window.bindDialogLightDismissFallback = bindDialogLightDismissFallback;

export function reolinkStreamTile(config = {}) {
    return {
        webrtcUrl: config.webrtcUrl || null,
        mp4Url: config.mp4Url || null,
        streamUrl: config.streamUrl || null,
        snapshotUrl: config.snapshotUrl || null,
        supportsTwoWayAudio: Boolean(config.supportsTwoWayAudio),
        cameraName: config.name || 'Camera',
        mode: 'idle',
        activeVideoUrl: null,
        videoReady: false,
        statusText: 'Verbinden...',
        twoWayActive: false,
        audioMuted: true,
        micError: null,
        snapshotSrc: null,
        pc: null,
        localStream: null,
        remoteStream: null,
        snapshotTimer: null,
        frameWatchdogTimer: null,
        framePollTimer: null,
        attemptId: 0,

        init() {
            this.connect(false);
        },

        destroy() {
            this.attemptId += 1;
            this.teardown();
        },

        clearWatchdogs() {
            if (this.frameWatchdogTimer) {
                clearTimeout(this.frameWatchdogTimer);
                this.frameWatchdogTimer = null;
            }
            if (this.framePollTimer) {
                clearInterval(this.framePollTimer);
                this.framePollTimer = null;
            }
        },

        teardown() {
            this.clearWatchdogs();

            if (this.snapshotTimer) {
                clearTimeout(this.snapshotTimer);
                this.snapshotTimer = null;
            }

            if (this.localStream) {
                this.localStream.getTracks().forEach((track) => track.stop());
                this.localStream = null;
            }

            if (this.pc) {
                try {
                    this.pc.ontrack = null;
                    this.pc.oniceconnectionstatechange = null;
                    this.pc.onconnectionstatechange = null;
                    this.pc.close();
                } catch (_) {
                    // Ignore peer close errors
                }
                this.pc = null;
            }

            this.remoteStream = null;
            this.videoReady = false;
            this.activeVideoUrl = null;

            if (this.$refs?.videoEl) {
                this.$refs.videoEl.srcObject = null;
            }
        },

        isLocalNetworkUrl(rawUrl) {
            if (!rawUrl) return false;
            try {
                const host = new URL(rawUrl, window.location.origin).hostname.toLowerCase();
                if (host === 'localhost' || host === '127.0.0.1' || host === '::1') return true;
                if (host.endsWith('.lan') || host.endsWith('.local')) return true;
                if (/^10\./.test(host) || /^192\.168\./.test(host)) return true;
                if (/^172\.(1[6-9]|2\d|3[0-1])\./.test(host)) return true;
            } catch (_) {
                return false;
            }
            return false;
        },

        isMjpegStream(url) {
            if (!url) return false;
            return /(\.mjpg|\.mjpeg|mjpeg|stream\.mjpeg)/i.test(url);
        },

        refreshSnapshot() {
            if (!this.snapshotUrl) return;
            const sep = this.snapshotUrl.includes('?') ? '&' : '?';
            this.snapshotSrc = `${this.snapshotUrl}${sep}_t=${Date.now()}`;
        },

        scheduleNextSnapshot(attemptId, delayMs = 1500) {
            if (this.attemptId !== attemptId || this.mode !== 'snapshot') return;
            if (this.snapshotTimer) {
                clearTimeout(this.snapshotTimer);
            }
            this.snapshotTimer = setTimeout(() => {
                if (this.attemptId === attemptId && this.mode === 'snapshot') {
                    this.refreshSnapshot();
                }
            }, delayMs);
        },

        onSnapshotLoaded() {
            if (this.mode === 'snapshot') {
                this.scheduleNextSnapshot(this.attemptId, 1200);
            }
        },

        onSnapshotError() {
            if (this.mode === 'snapshot') {
                this.scheduleNextSnapshot(this.attemptId, 2500);
            }
        },

        markVideoReady(videoEl, liveLabel) {
            if (!videoEl || (videoEl.videoWidth || 0) <= 0) {
                return false;
            }

            this.videoReady = true;
            this.clearWatchdogs();
            this.statusText = liveLabel;
            return true;
        },

        onVideoElementReady(event, expectedMode) {
            if (this.mode !== expectedMode) return;
            const el = event?.target;
            const label = expectedMode === 'webrtc'
                ? (this.twoWayActive ? '2-WEG AUDIO ACTIEF' : 'WEBRTC LIVE')
                : 'LIVE STREAM';
            this.markVideoReady(el, label);
        },

        onVideoElementError() {
            if (this.mode === 'video') {
                this.fallbackToSnapshot(this.attemptId);
            }
        },

        fallbackToVideoStream(attemptId) {
            if (this.attemptId !== attemptId) return;

            const candidateUrl = this.streamUrl || this.mp4Url;
            if (!candidateUrl) {
                this.fallbackToSnapshot(attemptId);
                return;
            }

            this.teardown();
            this.twoWayActive = false;

            if (this.isMjpegStream(candidateUrl)) {
                this.activeVideoUrl = candidateUrl;
                this.mode = 'mjpeg';
                this.videoReady = true;
                this.statusText = 'LIVE STREAM';
                return;
            }

            if (this.snapshotUrl && !this.snapshotSrc) {
                this.refreshSnapshot();
            }

            const sep = candidateUrl.includes('?') ? '&' : '?';
            this.activeVideoUrl = `${candidateUrl}${sep}_t=${Date.now()}`;
            this.mode = 'video';
            this.videoReady = false;
            this.statusText = 'STREAM LADEN...';

            this.$nextTick(() => {
                if (this.attemptId !== attemptId || this.mode !== 'video') return;
                const videoEl = this.$refs?.mp4VideoEl;
                if (videoEl) {
                    videoEl.muted = this.audioMuted;
                    videoEl.playsInline = true;
                    videoEl.play().catch(() => {});
                }
            });

            this.framePollTimer = setInterval(() => {
                if (this.attemptId !== attemptId || this.mode !== 'video') {
                    this.clearWatchdogs();
                    return;
                }
                const videoEl = this.$refs?.mp4VideoEl;
                if (videoEl && videoEl.videoWidth > 0) {
                    this.markVideoReady(videoEl, 'LIVE STREAM');
                }
            }, 400);

            this.frameWatchdogTimer = setTimeout(() => {
                if (this.attemptId !== attemptId || this.mode !== 'video') return;
                const videoEl = this.$refs?.mp4VideoEl;
                if (!videoEl || videoEl.videoWidth <= 0) {
                    this.fallbackToSnapshot(attemptId);
                }
            }, 6000);
        },

        fallbackToSnapshot(attemptId) {
            if (this.attemptId !== attemptId) return;

            this.teardown();
            this.twoWayActive = false;

            if (this.snapshotUrl) {
                this.mode = 'snapshot';
                this.statusText = 'LIVE SNAPSHOT';
                this.refreshSnapshot();
                return;
            }

            this.mode = 'unconfigured';
            this.statusText = 'WACHT OP STREAM-URL';
        },

        async connect(withTwoWayMic = false) {
            this.attemptId += 1;
            const attemptId = this.attemptId;

            this.teardown();
            this.micError = null;

            if (this.snapshotUrl) {
                this.refreshSnapshot();
            }

            if (this.webrtcUrl && typeof RTCPeerConnection !== 'undefined') {
                this.mode = 'connecting';
                this.statusText = withTwoWayMic ? '2-WEG AUDIO STARTEN...' : 'WEBRTC VERBINDEN...';

                try {
                    const iceServers = this.isLocalNetworkUrl(this.webrtcUrl)
                        ? []
                        : [{ urls: 'stun:stun.l.google.com:19302' }];

                    const pc = new RTCPeerConnection({ iceServers });
                    this.pc = pc;
                    this.remoteStream = new MediaStream();

                    pc.addTransceiver('video', { direction: 'recvonly' });

                    if (withTwoWayMic && this.supportsTwoWayAudio) {
                        if (!navigator.mediaDevices?.getUserMedia) {
                            this.micError = 'Microfoon vereist HTTPS of localhost in Android browser.';
                            this.twoWayActive = false;
                            pc.addTransceiver('audio', { direction: 'recvonly' });
                        } else {
                            try {
                                this.localStream = await navigator.mediaDevices.getUserMedia({
                                    audio: {
                                        echoCancellation: true,
                                        noiseSuppression: true,
                                        autoGainControl: true,
                                    },
                                    video: false,
                                });
                                this.localStream.getAudioTracks().forEach((track) => {
                                    pc.addTrack(track, this.localStream);
                                });
                                this.twoWayActive = true;
                                this.audioMuted = false;
                            } catch (_) {
                                this.micError = 'Microfoontoegang geweigerd op dit paneel.';
                                this.twoWayActive = false;
                                pc.addTransceiver('audio', { direction: 'recvonly' });
                            }
                        }
                    } else {
                        this.twoWayActive = false;
                        pc.addTransceiver('audio', { direction: 'recvonly' });
                    }

                    if (this.attemptId !== attemptId) {
                        return;
                    }

                    const liveLabel = this.twoWayActive ? '2-WEG AUDIO ACTIEF' : 'WEBRTC LIVE';

                    pc.ontrack = (event) => {
                        if (this.attemptId !== attemptId) return;
                        if (!this.remoteStream) {
                            this.remoteStream = new MediaStream();
                        }
                        if (event.streams && event.streams[0]) {
                            event.streams[0].getTracks().forEach((t) => {
                                if (!this.remoteStream.getTracks().some((existing) => existing.id === t.id)) {
                                    this.remoteStream.addTrack(t);
                                }
                            });
                        } else if (event.track) {
                            if (!this.remoteStream.getTracks().some((existing) => existing.id === event.track.id)) {
                                this.remoteStream.addTrack(event.track);
                            }
                        }

                        const videoEl = this.$refs?.videoEl;
                        if (videoEl) {
                            videoEl.muted = this.audioMuted;
                            videoEl.playsInline = true;
                            if (videoEl.srcObject !== this.remoteStream) {
                                videoEl.srcObject = this.remoteStream;
                            }
                            videoEl.play().catch(() => {});
                        }
                    };

                    const handlePeerFailure = () => {
                        if (this.attemptId !== attemptId) return;
                        const iceState = pc.iceConnectionState;
                        const connState = pc.connectionState;
                        if (iceState === 'failed' || connState === 'failed') {
                            this.fallbackToVideoStream(attemptId);
                        }
                    };

                    pc.oniceconnectionstatechange = handlePeerFailure;
                    pc.onconnectionstatechange = handlePeerFailure;

                    const offer = await pc.createOffer();
                    await pc.setLocalDescription(offer);

                    const controller = new AbortController();
                    const timer = setTimeout(() => controller.abort(), 8000);

                    const response = await fetch(this.webrtcUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/sdp' },
                        body: offer.sdp,
                        signal: controller.signal,
                    });

                    clearTimeout(timer);

                    if (!response.ok) {
                        throw new Error(`go2rtc HTTP ${response.status}`);
                    }

                    const answerSdp = await response.text();
                    if (this.attemptId !== attemptId) {
                        return;
                    }

                    await pc.setRemoteDescription({
                        type: 'answer',
                        sdp: answerSdp,
                    });

                    if (this.attemptId !== attemptId) {
                        return;
                    }

                    this.mode = 'webrtc';
                    this.statusText = 'VIDEO LADEN...';

                    this.framePollTimer = setInterval(() => {
                        if (this.attemptId !== attemptId || this.mode !== 'webrtc') {
                            this.clearWatchdogs();
                            return;
                        }
                        const videoEl = this.$refs?.videoEl;
                        if (videoEl && videoEl.videoWidth > 0) {
                            this.markVideoReady(videoEl, liveLabel);
                        }
                    }, 350);

                    // If WebRTC media fails to arrive or Android WebView cannot decode the stream,
                    // fall back cleanly over HTTP (:1984) to fMP4 and then live snapshots.
                    this.frameWatchdogTimer = setTimeout(() => {
                        if (this.attemptId !== attemptId || this.mode !== 'webrtc') return;
                        const videoEl = this.$refs?.videoEl;
                        if (!videoEl || videoEl.videoWidth <= 0) {
                            this.fallbackToVideoStream(attemptId);
                        }
                    }, 6000);

                    return;
                } catch (_) {
                    if (this.attemptId !== attemptId) {
                        return;
                    }
                    this.twoWayActive = false;
                    this.teardown();
                }
            }

            if (this.streamUrl || this.mp4Url) {
                this.fallbackToVideoStream(attemptId);
                return;
            }

            if (this.snapshotUrl) {
                this.fallbackToSnapshot(attemptId);
                return;
            }

            this.mode = 'unconfigured';
            this.statusText = 'WACHT OP STREAM-URL';
        },

        async toggleTwoWayAudio() {
            if (!this.supportsTwoWayAudio) {
                return;
            }

            if (this.twoWayActive) {
                this.audioMuted = true;
                await this.connect(false);
                return;
            }

            if (!this.webrtcUrl) {
                this.micError = 'Stel eerst go2rtc URL + stream in bij Admin → Camera\'s voor 2-weg audio.';
                return;
            }

            await this.connect(true);
        },

        toggleMute() {
            this.audioMuted = !this.audioMuted;
            if (this.$refs?.videoEl) {
                this.$refs.videoEl.muted = this.audioMuted;
            }
            if (this.$refs?.mp4VideoEl) {
                this.$refs.mp4VideoEl.muted = this.audioMuted;
            }
        },
    };
}

window.reolinkStreamTile = reolinkStreamTile;

export function isWithinSleepWindow(config) {
    if (!config || !config.enabled) {
        return false;
    }

    const parseMinutes = (value) => {
        const match = String(value || '').trim().match(/^(\d{1,2}):(\d{2})/);
        if (!match) return null;
        const hours = Number.parseInt(match[1], 10);
        const minutes = Number.parseInt(match[2], 10);
        if (hours < 0 || hours > 23 || minutes < 0 || minutes > 59) return null;
        return (hours * 60) + minutes;
    };

    const start = parseMinutes(config.start);
    const end = parseMinutes(config.end);
    if (start === null || end === null || start === end) {
        return false;
    }

    let currentMinutes;
    try {
        const parts = new Intl.DateTimeFormat('en-GB', {
            timeZone: config.timezone || 'Europe/Amsterdam',
            hour: '2-digit',
            minute: '2-digit',
            hour12: false,
        }).formatToParts(new Date());
        const h = Number.parseInt(parts.find((p) => p.type === 'hour')?.value ?? '', 10);
        const m = Number.parseInt(parts.find((p) => p.type === 'minute')?.value ?? '', 10);
        if (!Number.isNaN(h) && !Number.isNaN(m)) {
            currentMinutes = ((h % 24) * 60) + m;
        }
    } catch (_) {
        // Fallback to local wall-clock time below
    }

    if (currentMinutes === undefined) {
        const now = new Date();
        currentMinutes = (now.getHours() * 60) + now.getMinutes();
    }

    if (start > end) {
        return currentMinutes >= start || currentMinutes < end;
    }

    return currentMinutes >= start && currentMinutes < end;
}

window.isWithinSleepWindow = isWithinSleepWindow;

document.addEventListener('alpine:init', () => {
    if (window.Alpine && typeof window.Alpine.data === 'function') {
        window.Alpine.data('reolinkStreamTile', reolinkStreamTile);
    }
});

document.addEventListener('livewire:init', () => {
    if (!window.Livewire || typeof window.Livewire.hook !== 'function') {
        return;
    }

    window.Livewire.hook('request', ({ fail }) => {
        fail(({ status, content, preventDefault }) => {
            if (status === 419) {
                preventDefault();
                window.location.reload();
                return;
            }

            // During deployment maintenance mode (503) or post-deploy mismatch (500),
            // avoid blocking kiosk screens with modals and reload once the server recovers.
            if ((status === 503 || status === 500) && content !== null) {
                preventDefault();
                if (!window.__heimdallReloadScheduled) {
                    window.__heimdallReloadScheduled = true;
                    setTimeout(() => window.location.reload(), 5000);
                }
            }
        });
    });
});

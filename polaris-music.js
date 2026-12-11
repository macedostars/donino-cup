/**
 * Polaris Music & Polaris Radio Network — Frontend Module
 * Macedo Stars / Stars Polaris Ecosystem (Premium Experience 4.0)
 *
 * Uses React.createElement (compatible with index.html without JSX build step).
 */
(function (global) {
  "use strict";

  const React = global.React;
  if (!React) return;
  const { useState, useEffect, useMemo } = React;

  const API_BASE = "api/polaris_music.php";
  const FALLBACK_COVER = "https://images.unsplash.com/photo-1511671782779-c97d3d27a1d4?auto=format&fit=crop&w=400&q=80";
  const failedCovers = new Set();

  function safeCover(url) {
    return (!url || failedCovers.has(url)) ? FALLBACK_COVER : url;
  }

  function handleCoverError(e, origUrl) {
    if (origUrl) failedCovers.add(origUrl);
    if (e && e.target && e.target.src !== FALLBACK_COVER) {
      e.target.src = FALLBACK_COVER;
    }
  }

  function isSafeAudioUrl(url) {
    try {
      const u = new URL(String(url || "").trim());
      return u.protocol === "https:" || u.protocol === "http:";
    } catch (_) {
      return false;
    }
  }

  function formatTime(sec) {
    const s = Math.max(0, Math.floor(Number(sec) || 0));
    const m = Math.floor(s / 60);
    const r = s % 60;
    return m + ":" + (r < 10 ? "0" : "") + r;
  }

  function parseLrc(lrcText) {
    if (!lrcText) return [];
    const lines = [];
    String(lrcText).split(/\r?\n/).forEach((row) => {
      const m = row.match(/^\[(\d+):(\d+(?:\.\d+)?)\]\s*(.*)$/);
      if (m) {
        lines.push({ time: parseInt(m[1], 10) * 60 + parseFloat(m[2]), text: m[3] || "♪" });
      }
    });
    return lines;
  }

  // =========================================================================
  // GLOBAL SHARED AUDIO STORE (persists across navigation)
  // =========================================================================
  const audio = new Audio();
  audio.preload = "metadata";

  const store = {
    state: {
      mode: "music", // "music" | "radio"
      current: null,
      queue: [],
      queueIndex: -1,
      playing: false,
      loading: false,
      error: null,
      reconnecting: false,
      currentTime: 0,
      duration: 0,
      volume: 0.85,
      shuffle: false,
      repeat: "off", // "off" | "one" | "all"
      quality: "high", // "standard" | "high"
      expanded: false,
    },
    listeners: new Set(),
    reconnectTimer: null,
    reconnectAttempts: 0,

    subscribe(fn) {
      this.listeners.add(fn);
      return () => this.listeners.delete(fn);
    },
    emit() {
      const snap = { ...this.state };
      this.listeners.forEach((fn) => fn(snap));
    },
    setState(patch) {
      Object.assign(this.state, patch);
      this.emit();
    },

    playTrack(track, queueList) {
      if (!track || !isSafeAudioUrl(track.stream_url)) {
        this.setState({ error: "URL de áudio inválida ou não autorizada.", loading: false, playing: false });
        return;
      }
      clearTimeout(this.reconnectTimer);
      this.reconnectAttempts = 0;

      const list = Array.isArray(queueList) && queueList.length ? queueList : [track];
      const idx = list.findIndex((t) => t.id === track.id);

      this.setState({
        mode: "music",
        current: track,
        queue: list,
        queueIndex: idx >= 0 ? idx : 0,
        loading: true,
        error: null,
        reconnecting: false,
        currentTime: 0,
        duration: track.duration || 0,
      });

      audio.src = track.stream_url;
      audio.volume = this.state.volume;
      audio.play().catch((err) => {
        this.setState({ loading: false, playing: false, error: "Erro ao reproduzir faixa: " + (err.message || "stream indisponível") });
      });

      fetch(API_BASE + "?action=history_add", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ item: { ...track, type: "music" } }),
      }).catch(() => {});
    },

    playStation(station) {
      if (!station || !isSafeAudioUrl(station.stream_url)) {
        this.setState({ error: "Stream de rádio indisponível ou não autorizado.", loading: false, playing: false });
        return;
      }
      clearTimeout(this.reconnectTimer);
      this.reconnectAttempts = 0;

      this.setState({
        mode: "radio",
        current: station,
        loading: true,
        error: null,
        reconnecting: false,
        currentTime: 0,
        duration: 0,
      });

      audio.src = station.stream_url;
      audio.volume = this.state.volume;
      audio.play().catch(() => {
        this.attemptRadioReconnect();
      });

      fetch(API_BASE + "?action=history_add", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ item: { ...station, type: "radio" } }),
      }).catch(() => {});
    },

    attemptRadioReconnect() {
      if (this.state.mode !== "radio" || !this.state.current) return;
      if (this.reconnectAttempts >= 3) {
        this.setState({
          reconnecting: false,
          loading: false,
          playing: false,
          error: "Transmissão indisponível no momento. Tente outra estação.",
        });
        return;
      }
      this.reconnectAttempts += 1;
      this.setState({ reconnecting: true, loading: true, error: null });
      this.reconnectTimer = setTimeout(() => {
        if (this.state.mode === "radio" && this.state.current) {
          audio.src = this.state.current.stream_url;
          audio.play().catch(() => this.attemptRadioReconnect());
        }
      }, 2000 * this.reconnectAttempts);
    },

    togglePlay() {
      if (!this.state.current) return;
      if (audio.paused) {
        audio.play().catch(() => {});
      } else {
        audio.pause();
      }
    },

    next() {
      if (this.state.mode !== "music" || !this.state.queue.length) return;
      let nextIdx = this.state.queueIndex + 1;
      if (this.state.shuffle) {
        nextIdx = Math.floor(Math.random() * this.state.queue.length);
      } else if (nextIdx >= this.state.queue.length) {
        if (this.state.repeat === "all") nextIdx = 0;
        else return;
      }
      this.playTrack(this.state.queue[nextIdx], this.state.queue);
    },

    prev() {
      if (this.state.mode !== "music" || !this.state.queue.length) return;
      const prevIdx = this.state.queueIndex > 0 ? this.state.queueIndex - 1 : 0;
      this.playTrack(this.state.queue[prevIdx], this.state.queue);
    },

    seek(time) {
      if (this.state.mode !== "music") return;
      audio.currentTime = Number(time) || 0;
    },

    removeFromQueue(idx) {
      if (idx < 0 || idx >= this.state.queue.length) return;
      const q = this.state.queue.slice();
      q.splice(idx, 1);
      const newIdx = idx < this.state.queueIndex ? this.state.queueIndex - 1 : this.state.queueIndex;
      this.setState({ queue: q, queueIndex: Math.max(0, Math.min(newIdx, q.length - 1)) });
    },

    setVolume(v) {
      const vol = Math.max(0, Math.min(1, Number(v)));
      audio.volume = vol;
      this.setState({ volume: vol });
    },
  };

  audio.addEventListener("playing", () => store.setState({ playing: true, loading: false, reconnecting: false, error: null }));
  audio.addEventListener("pause", () => store.setState({ playing: false }));
  audio.addEventListener("waiting", () => store.setState({ loading: true }));
  audio.addEventListener("timeupdate", () => {
    if (store.state.mode === "music") {
      store.setState({ currentTime: audio.currentTime, duration: audio.duration || store.state.duration });
    }
  });
  audio.addEventListener("ended", () => {
    if (store.state.mode === "music") {
      if (store.state.repeat === "one") {
        audio.currentTime = 0;
        audio.play().catch(() => {});
      } else {
        store.next();
      }
    }
  });
  audio.addEventListener("error", () => {
    if (store.state.mode === "radio") {
      store.attemptRadioReconnect();
    } else {
      store.setState({ loading: false, playing: false, error: "Não foi possível carregar este áudio." });
    }
  });

  global.PolarisMusicStore = store;

  // =========================================================================
  // GLOBAL PERSISTENT MINI-PLAYER + EXPANDED PLAYER
  // =========================================================================
  function PolarisMusicMiniPlayer() {
    const [st, setSt] = useState(store.state);
    const [showLyrics, setShowLyrics] = useState(false);
    const [showQueue, setShowQueue] = useState(false);
    const [lyrics, setLyrics] = useState(null);
    useEffect(() => store.subscribe(setSt), []);

    useEffect(() => {
      if (!showLyrics || !st.current || st.mode !== "music") return;
      setLyrics({ loading: true });
      fetch(API_BASE + "?action=lyrics&artist=" + encodeURIComponent(st.current.artist || "") + "&title=" + encodeURIComponent(st.current.title || ""))
        .then((r) => r.json())
        .then((d) => setLyrics(d))
        .catch(() => setLyrics({ found: false, message: "Erro ao buscar letra." }));
    }, [showLyrics, st.current && st.current.id]);

    if (!st.current) return null;

    const isRadio = st.mode === "radio";
    const title = isRadio ? st.current.name : st.current.title;
    const sub = isRadio ? (st.current.program || st.current.category) : st.current.artist;
    const cover = (isRadio ? st.current.favicon : st.current.cover) || FALLBACK_COVER;

    return React.createElement(
      React.Fragment,
      null,
      React.createElement(
        "div",
        { className: "pm-mini-player", role: "region", "aria-label": "Player Global Polaris Music" },
        React.createElement(
          "div",
          { className: "pm-mini-info", onClick: () => store.setState({ expanded: true }), style: { cursor: "pointer" } },
          React.createElement("img", { src: cover, alt: title, className: "pm-mini-cover", onError: (e) => { e.target.src = FALLBACK_COVER; } }),
          React.createElement(
            "div",
            { style: { minWidth: 0 } },
            React.createElement("div", { className: "pm-card-title" }, title),
            React.createElement(
              "div",
              { className: "pm-card-sub" },
              isRadio && React.createElement("span", { className: "pm-badge pm-badge-live", style: { marginRight: 6 } }, st.reconnecting ? "RECONECTANDO..." : "Rádio ao vivo"),
              !isRadio && st.current.content_type && React.createElement("span", { className: "pm-badge", style: { marginRight: 6 } }, st.current.content_type),
              st.error ? React.createElement("span", { style: { color: "#ef4444" } }, st.error) : (sub + (st.current.source_label ? " • " + st.current.source_label : ""))
            )
          )
        ),
        !isRadio &&
          React.createElement(
            "div",
            { className: "pm-mini-progress" },
            React.createElement("span", null, formatTime(st.currentTime)),
            React.createElement("input", {
              type: "range",
              min: 0,
              max: st.duration || 100,
              value: st.currentTime,
              onChange: (e) => store.seek(e.target.value),
              "aria-label": "Progresso da música",
            }),
            React.createElement("span", null, formatTime(st.duration))
          ),
        React.createElement(
          "div",
          { className: "pm-mini-controls" },
          !isRadio && React.createElement("button", { className: "pm-btn pm-btn-ghost", onClick: () => store.prev(), "aria-label": "Anterior" }, "⏮"),
          React.createElement(
            "button",
            { className: "pm-btn", onClick: () => store.togglePlay(), "aria-label": st.playing ? "Pausar" : "Reproduzir" },
            st.loading ? "⏳" : st.playing ? "⏸" : "▶"
          ),
          !isRadio && React.createElement("button", { className: "pm-btn pm-btn-ghost", onClick: () => store.next(), "aria-label": "Próxima" }, "⏭"),
          React.createElement("input", {
            type: "range",
            min: 0,
            max: 1,
            step: 0.05,
            value: st.volume,
            onChange: (e) => store.setVolume(e.target.value),
            style: { width: 70 },
            "aria-label": "Volume",
          }),
          React.createElement("button", { className: "pm-btn pm-btn-ghost", onClick: () => store.setState({ expanded: true }), "aria-label": "Expandir player" }, "⤢")
        )
      ),
      st.expanded &&
        React.createElement(
          "div",
          { className: "pm-expanded-overlay", onClick: () => store.setState({ expanded: false }) },
          React.createElement(
            "div",
            { className: "pm-expanded-card", onClick: (e) => e.stopPropagation() },
            React.createElement("img", { src: cover, alt: title, className: "pm-expanded-cover", onError: (e) => { e.target.src = FALLBACK_COVER; } }),
            React.createElement("h2", { style: { margin: "0 0 6px", fontFamily: "var(--pm-font-display)" } }, title),
            React.createElement("p", { style: { margin: "0 0 16px", color: "var(--pm-text-muted)" } }, sub),
            React.createElement(
              "div",
              { style: { display: "flex", justifyContent: "center", gap: 10, marginBottom: 16 } },
              !isRadio &&
                React.createElement(
                  "button",
                  { className: "pm-btn pm-btn-ghost", onClick: () => store.setState({ shuffle: !st.shuffle }) },
                  st.shuffle ? "🔀 Aleatório: ON" : "🔀 Aleatório"
                ),
              !isRadio &&
                React.createElement(
                  "button",
                  {
                    className: "pm-btn pm-btn-ghost",
                    onClick: () => store.setState({ repeat: st.repeat === "off" ? "all" : st.repeat === "all" ? "one" : "off" }),
                  },
                  "🔁 Repetir: " + st.repeat.toUpperCase()
                ),
              React.createElement(
                "button",
                { className: "pm-btn pm-btn-ghost", onClick: () => store.setState({ quality: st.quality === "high" ? "standard" : "high" }) },
                "🎧 Qualidade: " + (st.quality === "high" ? "Alta" : "Padrão")
              ),
              !isRadio &&
                React.createElement(
                  "button",
                  { className: "pm-btn pm-btn-ghost", onClick: () => setShowLyrics(!showLyrics) },
                  showLyrics ? "🎤 Ocultar Letra" : "🎤 Letra"
                ),
              !isRadio &&
                React.createElement(
                  "button",
                  { className: "pm-btn pm-btn-ghost", onClick: () => setShowQueue(!showQueue) },
                  "📋 Fila (" + (st.queue || []).length + ")"
                )
            ),
            showQueue && !isRadio &&
              React.createElement(
                "div",
                { className: "pm-lyrics-box", style: { maxHeight: 180 } },
                !(st.queue || []).length
                  ? "Fila vazia."
                  : st.queue.map((qt, idx) =>
                      React.createElement(
                        "div",
                        { key: (qt.id || idx) + "-" + idx, className: "pm-lyric-line" + (idx === st.queueIndex ? " active" : ""), style: { display: "flex", justifyContent: "space-between", alignItems: "center", gap: 8 } },
                        React.createElement("span", { style: { cursor: "pointer", flex: 1 }, onClick: () => store.playTrack(qt, st.queue) }, (idx + 1) + ". " + qt.title + " — " + qt.artist),
                        React.createElement("button", { className: "pm-btn pm-btn-ghost", style: { padding: "2px 8px", fontSize: "0.75rem" }, onClick: () => store.removeFromQueue(idx) }, "✕")
                      )
                    )
              ),
            showLyrics && !isRadio &&
              React.createElement(
                "div",
                { className: "pm-lyrics-box" },
                !lyrics || lyrics.loading
                  ? "Buscando letra..."
                  : !lyrics.found
                  ? (lyrics.message || "Letra não disponível para esta faixa.")
                  : lyrics.synced
                  ? (() => {
                      const lines = parseLrc(lyrics.syncedLyrics);
                      let activeIdx = -1;
                      for (let i = 0; i < lines.length; i++) {
                        if (lines[i].time <= st.currentTime) activeIdx = i;
                      }
                      return lines.map((ln, idx) =>
                        React.createElement("div", { key: idx, className: "pm-lyric-line" + (idx === activeIdx ? " active" : "") }, ln.text)
                      );
                    })()
                  : React.createElement("pre", { style: { whiteSpace: "pre-wrap", fontFamily: "inherit", margin: 0 } }, lyrics.plainLyrics)
              ),
            React.createElement("button", { className: "pm-btn", onClick: () => store.setState({ expanded: false }) }, "Minimizar Player")
          )
        )
    );
  }

  // =========================================================================
  // MAIN POLARIS MUSIC & RADIO NETWORK VIEW
  // =========================================================================
  function PolarisMusicView() {
    const [tab, setTab] = useState("home");
    const [query, setQuery] = useState("");
    const [tracks, setTracks] = useState([]);
    const [musicPage, setMusicPage] = useState(1);
    const [hasMoreMusic, setHasMoreMusic] = useState(false);
    const [musicCategories, setMusicCategories] = useState([]);
    const [activeMusicCat, setActiveMusicCat] = useState("");
    const [stations, setStations] = useState([]);
    const [categories, setCategories] = useState([]);
    const [activeCat, setActiveCat] = useState("brasil");
    const [ownStations, setOwnStations] = useState([]);
    const [library, setLibrary] = useState({ favorites_tracks: [], favorites_stations: [], favorites_albums: [], favorites_artists: [], playlists: [], history: [] });
    const [newPlaylistName, setNewPlaylistName] = useState("");
    const [newPlaylistPublic, setNewPlaylistPublic] = useState(false);
    const [loading, setLoading] = useState(false);

    // Indie submission form state
    const [indieForm, setIndieForm] = useState({ title: "", artist: "", album: "", genre: "Independentes", stream_url: "", authorized: false });
    const [indieMsg, setIndieMsg] = useState("");

    // Own station form state
    const [ownForm, setOwnForm] = useState({ name: "", slogan: "", category: "Brasil", visual_color: "#38bdf8", stream_url: "" });
    const [ownMsg, setOwnMsg] = useState("");

    // Polaris Music Video 2.0 state
    const [videos, setVideos] = useState([]);
    const [activeVideo, setActiveVideo] = useState(null);
    const [videoMsg, setVideoMsg] = useState("");
    const [videoFormat, setVideoFormat] = useState("all");
    const [videoKeyConfigured, setVideoKeyConfigured] = useState(true);

    // Central de Downloads state
    const [downloads, setDownloads] = useState([]);

    // Organized Discovery, Artists & Smart Search state (Order 26)
    const [homeSections, setHomeSections] = useState(null);
    const [releasePeriod, setReleasePeriod] = useState("90d");
    const [catalogSubView, setCatalogSubView] = useState("tracks"); // "tracks" | "artists" | "artist_detail"
    const [artistsList, setArtistsList] = useState([]);
    const [artistLetter, setArtistLetter] = useState("");
    const [artistOrigin, setArtistOrigin] = useState("all");
    const [artistSort, setArtistSort] = useState("name");
    const [albumsList, setAlbumsList] = useState([]);
    const [albumType, setAlbumType] = useState("all");
    const [selectedArtist, setSelectedArtist] = useState(null);
    const [smartResults, setSmartResults] = useState(null);
    const [searchSort, setSearchSort] = useState("relevance");

    useEffect(() => {
      loadMusic("");
      loadMusicCategories();
      loadHomeSections("90d");
      loadArtists("", "", "all");
      loadAlbums("", "all");
      loadCategories();
      loadStations("brasil", "");
      loadOwnStations();
      loadLibrary();
      loadVideos("");
    }, []);

    function loadVideos(q, fmt) {
      const f = fmt || videoFormat || "all";
      const term = String(q || "").trim();
      const endpoint = term === ""
        ? (API_BASE + "?action=video_catalog_list&format=" + encodeURIComponent(f) + "&page=1")
        : (API_BASE + "?action=video_search&q=" + encodeURIComponent(term) + "&format=" + encodeURIComponent(f));
      fetch(endpoint)
        .then((r) => r.json())
        .then((d) => {
          setVideoKeyConfigured(term === "" ? true : (d.key_configured !== false));
          setVideos(d.videos || []);
          setVideoMsg(d.message || d.error || "");
          if (d.videos && d.videos.length) {
            setActiveVideo(d.videos[0]);
          } else {
            setActiveVideo(null);
          }
        })
        .catch(() => setVideoMsg("Erro ao consultar serviço de vídeos."));
    }

    function openVideoForTrack(track) {
      setTab("video");
      setQuery((track.artist || "") + " " + (track.title || ""));
      fetch(API_BASE + "?action=video_for_track&artist=" + encodeURIComponent(track.artist || "") + "&title=" + encodeURIComponent(track.title || ""))
        .then((r) => r.json())
        .then((d) => {
          setVideoKeyConfigured(d.key_configured !== false);
          setVideos(d.videos || []);
          setVideoMsg(d.message || d.error || "");
          if (d.videos && d.videos.length) {
            playVideoSynced(d.videos[0]);
          } else {
            setActiveVideo(null);
          }
        })
        .catch(() => {});
    }

    function nextVideo() {
      if (!videos.length || !activeVideo) return;
      const idx = videos.findIndex((v) => v.video_id === activeVideo.video_id);
      const next = videos[(idx + 1) % videos.length];
      if (next) playVideoSynced(next);
    }

    function playVideoSynced(v) {
      if (!audio.paused) {
        audio.pause();
      }
      setActiveVideo(v);
      fetch(API_BASE + "?action=history_add", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ item: { id: "yt-" + v.video_id, title: v.title, artist: v.channel, type: "video" } }),
      }).catch(() => {});
    }

    function startAuthorizedDownload(track) {
      const dlId = track.id + "-" + Date.now();
      setDownloads((prev) => [{ id: dlId, track, status: "aguardando", progress: 0, error: null }, ...prev]);

      fetch(API_BASE + "?action=download_authorize", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ source: track.source, stream_url: track.stream_url }),
      })
        .then((r) => r.json().then((d) => ({ status: r.status, data: d })))
        .then(({ status, data }) => {
          if (!data.ok || !data.allowed) {
            setDownloads((prev) => prev.map((d) => (d.id === dlId ? { ...d, status: "falhou", error: data.reason || "Não autorizado (" + status + ")" } : d)));
            return;
          }
          setDownloads((prev) => prev.map((d) => (d.id === dlId ? { ...d, status: "baixando", progress: 45 } : d)));
          const a = document.createElement("a");
          a.href = data.download_url;
          a.download = (track.title || "faixa") + ".mp3";
          a.target = "_blank";
          a.rel = "noopener noreferrer";
          document.body.appendChild(a);
          a.click();
          document.body.removeChild(a);
          setDownloads((prev) => prev.map((d) => (d.id === dlId ? { ...d, status: "concluído", progress: 100 } : d)));
        })
        .catch(() => {
          setDownloads((prev) => prev.map((d) => (d.id === dlId ? { ...d, status: "falhou", error: "Erro de conexão ao autorizar download." } : d)));
        });
    }

    function loadMusic(q, pageNum = 1, append = false) {
      setLoading(true);
      fetch(API_BASE + "?action=music_search&q=" + encodeURIComponent(q || "") + "&page=" + pageNum + "&limit=24")
        .then((r) => r.json())
        .then((d) => {
          if (d.ok) {
            setTracks((prev) => (append ? prev.concat(d.tracks || []) : (d.tracks || [])));
            setMusicPage(pageNum);
            setHasMoreMusic(!!d.has_more);
          }
        })
        .finally(() => setLoading(false));
    }

    function loadMusicCategories() {
      fetch(API_BASE + "?action=music_categories")
        .then((r) => r.json())
        .then((d) => { if (d.ok) setMusicCategories(d.categories || []); })
        .catch(() => {});
    }

    function loadHomeSections(period) {
      fetch(API_BASE + "?action=home_sections&period=" + encodeURIComponent(period || "90d"))
        .then((r) => r.json())
        .then((d) => { if (d.ok) setHomeSections(d); })
        .catch(() => {});
    }

    function loadArtists(q, letter, origin, sortBy) {
      fetch(API_BASE + "?action=artists_list&q=" + encodeURIComponent(q || "") + "&letter=" + encodeURIComponent(letter || "") + "&origin=" + encodeURIComponent(origin || "all") + "&sort=" + encodeURIComponent(sortBy || "name"))
        .then((r) => r.json())
        .then((d) => { if (d.ok) setArtistsList(d.artists || []); })
        .catch(() => {});
    }

    function loadAlbums(q, type) {
      fetch(API_BASE + "?action=albums_list&q=" + encodeURIComponent(q || "") + "&type=" + encodeURIComponent(type || "all"))
        .then((r) => r.json())
        .then((d) => { if (d.ok) setAlbumsList(d.albums || []); })
        .catch(() => {});
    }

    function openArtist(name) {
      setTab("catalog");
      setCatalogSubView("artist_detail");
      fetch(API_BASE + "?action=artist_detail&name=" + encodeURIComponent(name))
        .then((r) => r.json())
        .then((d) => { if (d.ok) setSelectedArtist(d.artist); })
        .catch(() => {});
    }

    function loadCategories() {
      fetch(API_BASE + "?action=radio_categories")
        .then((r) => r.json())
        .then((d) => { if (d.ok) setCategories(d.categories || []); });
    }

    function loadStations(cat, q) {
      setLoading(true);
      fetch(API_BASE + "?action=radio_search&category=" + encodeURIComponent(cat) + "&q=" + encodeURIComponent(q || ""))
        .then((r) => r.json())
        .then((d) => { if (d.ok) setStations(d.stations || []); })
        .finally(() => setLoading(false));
    }

    function loadOwnStations() {
      fetch(API_BASE + "?action=own_stations_list")
        .then((r) => r.json())
        .then((d) => { if (d.ok) setOwnStations(d.stations || []); });
    }

    function loadLibrary() {
      fetch(API_BASE + "?action=library_get")
        .then((r) => r.json())
        .then((d) => { if (d.ok && d.library) setLibrary(d.library); });
    }

    function toggleFavorite(type, item) {
      fetch(API_BASE + "?action=favorite_toggle", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ type, item }),
      })
        .then((r) => r.json())
        .then((d) => { if (d.ok && d.library) setLibrary(d.library); });
    }

    function createPlaylist(e) {
      e.preventDefault();
      if (!newPlaylistName.trim()) return;
      fetch(API_BASE + "?action=playlist_save", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ name: newPlaylistName.trim(), public: newPlaylistPublic, tracks: [] }),
      })
        .then((r) => r.json())
        .then((d) => {
          if (d.ok && d.library) {
            setLibrary(d.library);
            setNewPlaylistName("");
          }
        });
    }

    function deletePlaylist(plId) {
      fetch(API_BASE + "?action=playlist_delete", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ id: plId }),
      })
        .then((r) => r.json())
        .then((d) => { if (d.ok && d.library) setLibrary(d.library); });
    }

    function addTrackToFirstPlaylist(track) {
      const pls = library.playlists || [];
      if (!pls.length) return;
      fetch(API_BASE + "?action=playlist_add_track", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ playlist_id: pls[0].id, track }),
      })
        .then((r) => r.json())
        .then((d) => { if (d.ok && d.library) setLibrary(d.library); });
    }

    function submitIndie(e) {
      e.preventDefault();
      setIndieMsg("");
      fetch(API_BASE + "?action=indie_submit", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(indieForm),
      })
        .then((r) => r.json())
        .then((d) => {
          if (d.ok) {
            setIndieMsg("Faixa independente autorizada adicionada ao catálogo!");
            setIndieForm({ title: "", artist: "", album: "", genre: "Independentes", stream_url: "", authorized: false });
            loadMusic("");
          } else {
            setIndieMsg(d.error || "Erro ao enviar faixa.");
          }
        });
    }

    function submitOwnStation(e) {
      e.preventDefault();
      setOwnMsg("");
      fetch(API_BASE + "?action=own_stations_save", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(ownForm),
      })
        .then((r) => r.json())
        .then((d) => {
          if (d.ok) {
            setOwnMsg("Emissora própria cadastrada com sucesso!");
            setOwnForm({ name: "", slogan: "", category: "Brasil", visual_color: "#38bdf8", stream_url: "" });
            loadOwnStations();
          } else {
            setOwnMsg(d.error || "Erro ao cadastrar emissora.");
          }
        });
    }

    function handleSearch(e) {
      e.preventDefault();
      if (tab === "radio") {
        loadStations(activeCat, query);
      } else if (tab === "video") {
        loadVideos(query);
      } else {
        setTab("catalog");
        setCatalogSubView("tracks");
        loadMusic(query);
        if (query.trim()) {
          fetch(API_BASE + "?action=smart_search&q=" + encodeURIComponent(query) + "&sort=" + encodeURIComponent(searchSort))
            .then((r) => r.json())
            .then((d) => { if (d.ok) setSmartResults(d); })
            .catch(() => {});
        } else {
          setSmartResults(null);
        }
      }
    }

    const favTrackIds = useMemo(() => new Set((library.favorites_tracks || []).map((t) => t.id)), [library]);
    const favStationIds = useMemo(() => new Set((library.favorites_stations || []).map((s) => s.id)), [library]);
    const favArtistIds = useMemo(() => new Set((library.favorites_artists || []).map((a) => a.id)), [library]);

    return React.createElement(
      "div",
      { className: "pm-container" },
      // Header
      React.createElement(
        "div",
        { className: "pm-header" },
        React.createElement(
          "div",
          { className: "pm-brand" },
          React.createElement("h1", null, "POLARIS MUSIC"),
          React.createElement("p", null, "Streaming musical, rádios e videoclipes — Stars Polaris")
        ),
        React.createElement(
          "form",
          { className: "pm-search-bar", onSubmit: handleSearch },
          React.createElement("input", {
            className: "pm-input",
            placeholder: tab === "radio" ? "Buscar rádios..." : "Buscar música, artista, álbum ou gênero...",
            value: query,
            onChange: (e) => setQuery(e.target.value),
          }),
          React.createElement("button", { type: "submit", className: "pm-btn" }, "Buscar")
        )
      ),

      // Navigation Tabs
      React.createElement(
        "div",
        { className: "pm-tabs" },
        [
          ["home", "Início"],
          ["catalog", "Música"],
          ["radio", "Rádio"],
          ["video", "Vídeos"],
          ["library", "Biblioteca"],
        ].map(([id, label]) =>
          React.createElement(
            "button",
            {
              key: id,
              className: "pm-tab" + (tab === id ? " active" : ""),
              onClick: () => setTab(id),
            },
            label
          )
        )
      ),

      loading && React.createElement("p", { style: { color: "var(--pm-accent)" } }, "Carregando catálogo e metadados..."),

      // TAB: HOME (Order 27 Organized Sequence)
      tab === "home" &&
        React.createElement(
          "div",
          null,
          // 1. Radar de Lançamentos
          React.createElement(
            "div",
            { style: { display: "flex", flexWrap: "wrap", alignItems: "center", justifyContent: "space-between", gap: 10, marginBottom: 12 } },
            React.createElement("h2", { style: { fontFamily: "var(--pm-font-display)", margin: 0 } }, "Radar de Lançamentos"),
            React.createElement(
              "div",
              { className: "pm-chips", style: { marginBottom: 0 } },
              [["7d", "7 dias"], ["30d", "30 dias"], ["90d", "90 dias"], ["year", "Este ano"]].map(([p, lbl]) =>
                React.createElement("button", { key: p, className: "pm-chip" + (releasePeriod === p ? " active" : ""), onClick: () => { setReleasePeriod(p); loadHomeSections(p); } }, lbl)
              )
            )
          ),
          homeSections && homeSections.recent_releases && homeSections.recent_releases.length > 0
            ? React.createElement(
                "div",
                { className: "pm-grid", style: { marginBottom: 24 } },
                homeSections.recent_releases.map((t) =>
                  React.createElement(
                    "div",
                    { key: t.id, className: "pm-card" },
                    React.createElement("img", { src: t.cover || FALLBACK_COVER, alt: t.title, className: "pm-cover", onError: (e) => { e.target.src = FALLBACK_COVER; } }),
                    React.createElement("div", { className: "pm-card-title", title: t.title }, t.title),
                    React.createElement("div", { className: "pm-card-sub", style: { cursor: "pointer", textDecoration: "underline" }, onClick: () => openArtist(t.artist) }, t.artist),
                    React.createElement("span", { className: "pm-badge" }, (t.release_date || "") + " • " + (t.content_type || "Faixa")),
                    React.createElement("button", { className: "pm-btn", onClick: () => store.playTrack(t, homeSections.recent_releases) }, "▶ Tocar")
                  )
                )
              )
            : React.createElement("p", { style: { color: "var(--pm-text-muted)", marginBottom: 24 } }, "Nenhum lançamento com data confirmada neste período."),

          // 1b. Novidades brasileiras
          homeSections && homeSections.br_releases && homeSections.br_releases.length > 0 &&
            React.createElement(
              "div",
              { style: { marginBottom: 24 } },
              React.createElement("h2", { style: { fontFamily: "var(--pm-font-display)", marginBottom: 12 } }, "Novidades Brasileiras"),
              React.createElement(
                "div",
                { className: "pm-grid" },
                homeSections.br_releases.slice(0, 6).map((t) =>
                  React.createElement(
                    "div",
                    { key: "br-" + t.id, className: "pm-card" },
                    React.createElement("img", { src: safeCover(t.cover), alt: t.title, className: "pm-cover", onError: (e) => handleCoverError(e, t.cover) }),
                    React.createElement("div", { className: "pm-card-title" }, t.title),
                    React.createElement("div", { className: "pm-card-sub", style: { cursor: "pointer" }, onClick: () => openArtist(t.artist) }, t.artist + " • " + (t.release_date || "")),
                    React.createElement("button", { className: "pm-btn", onClick: () => store.playTrack(t, homeSections.br_releases) }, "▶ Tocar")
                  )
                )
              )
            ),

          // 2. Lançamentos da Semana
          homeSections && homeSections.week_releases && homeSections.week_releases.length > 0 &&
            React.createElement(
              "div",
              { style: { marginBottom: 24 } },
              React.createElement("h2", { style: { fontFamily: "var(--pm-font-display)", marginBottom: 12 } }, "Lançamentos da Semana"),
              React.createElement(
                "div",
                { className: "pm-grid" },
                homeSections.week_releases.slice(0, 6).map((t) =>
                  React.createElement(
                    "div",
                    { key: "wk-" + t.id, className: "pm-card" },
                    React.createElement("img", { src: t.cover || FALLBACK_COVER, alt: t.title, className: "pm-cover", onError: (e) => { e.target.src = FALLBACK_COVER; } }),
                    React.createElement("div", { className: "pm-card-title" }, t.title),
                    React.createElement("div", { className: "pm-card-sub", style: { cursor: "pointer" }, onClick: () => openArtist(t.artist) }, t.artist + " • " + (t.release_date || "")),
                    React.createElement("button", { className: "pm-btn", onClick: () => store.playTrack(t, homeSections.week_releases) }, "▶ Tocar")
                  )
                )
              )
            ),

          // 3. Álbuns Recentes
          homeSections && homeSections.albums_recent && homeSections.albums_recent.length > 0 &&
            React.createElement(
              "div",
              { style: { marginBottom: 24 } },
              React.createElement("h2", { style: { fontFamily: "var(--pm-font-display)", marginBottom: 12 } }, "Álbuns Recentes"),
              React.createElement(
                "div",
                { className: "pm-grid" },
                homeSections.albums_recent.slice(0, 6).map((t) =>
                  React.createElement(
                    "div",
                    { key: "alb-" + t.id, className: "pm-card" },
                    React.createElement("img", { src: t.cover || FALLBACK_COVER, alt: t.album, className: "pm-cover", onError: (e) => { e.target.src = FALLBACK_COVER; } }),
                    React.createElement("div", { className: "pm-card-title" }, t.album || t.title),
                    React.createElement("div", { className: "pm-card-sub", style: { cursor: "pointer" }, onClick: () => openArtist(t.artist) }, t.artist + " • " + (t.release_date || "")),
                    React.createElement("button", { className: "pm-btn", onClick: () => store.playTrack(t, homeSections.albums_recent) }, "▶ Tocar")
                  )
                )
              )
            ),

          // 4. Singles e EPs
          homeSections && homeSections.singles_eps && homeSections.singles_eps.length > 0 &&
            React.createElement(
              "div",
              { style: { marginBottom: 24 } },
              React.createElement("h2", { style: { fontFamily: "var(--pm-font-display)", marginBottom: 12 } }, "Singles e EPs"),
              React.createElement(
                "div",
                { className: "pm-grid" },
                homeSections.singles_eps.slice(0, 6).map((t) =>
                  React.createElement(
                    "div",
                    { key: "sg-" + t.id, className: "pm-card" },
                    React.createElement("img", { src: t.cover || FALLBACK_COVER, alt: t.title, className: "pm-cover", onError: (e) => { e.target.src = FALLBACK_COVER; } }),
                    React.createElement("div", { className: "pm-card-title" }, t.title),
                    React.createElement("div", { className: "pm-card-sub", style: { cursor: "pointer" }, onClick: () => openArtist(t.artist) }, t.artist),
                    React.createElement("button", { className: "pm-btn", onClick: () => store.playTrack(t, homeSections.singles_eps) }, "▶ Tocar")
                  )
                )
              )
            ),

          // 5. Em alta (Audius Trending — separado de Lançamentos recentes)
          homeSections && homeSections.trending && homeSections.trending.length > 0 &&
            React.createElement(
              "div",
              { style: { marginBottom: 24 } },
              React.createElement("h2", { style: { fontFamily: "var(--pm-font-display)", marginBottom: 4 } }, "Em alta"),
              React.createElement("p", { style: { margin: "0 0 12px", fontSize: "0.8rem", color: "var(--pm-text-muted)" } }, "Tendências Audius • não classificado automaticamente como lançamento recente"),
              React.createElement(
                "div",
                { className: "pm-grid" },
                homeSections.trending.slice(0, 6).map((t) =>
                  React.createElement(
                    "div",
                    { key: "tr-" + t.id, className: "pm-card" },
                    React.createElement("img", { src: t.cover || FALLBACK_COVER, alt: t.title, className: "pm-cover", onError: (e) => { e.target.src = FALLBACK_COVER; } }),
                    React.createElement("div", { className: "pm-card-title" }, t.title),
                    React.createElement("div", { className: "pm-card-sub", style: { cursor: "pointer" }, onClick: () => openArtist(t.artist) }, t.artist),
                    React.createElement("span", { className: "pm-badge" }, "Em alta • Audius"),
                    React.createElement("button", { className: "pm-btn", onClick: () => store.playTrack(t, homeSections.trending) }, "▶ Tocar")
                  )
                )
              )
            ),

          // 6. Artistas em Destaque
          homeSections && homeSections.new_artists && homeSections.new_artists.length > 0 &&
            React.createElement(
              "div",
              { style: { marginBottom: 24 } },
              React.createElement(
                "div",
                { style: { display: "flex", justifyContent: "space-between", alignItems: "center", marginBottom: 12 } },
                React.createElement("h2", { style: { fontFamily: "var(--pm-font-display)", margin: 0 } }, "Artistas em Destaque"),
                React.createElement("button", { className: "pm-btn pm-btn-ghost", onClick: () => { setTab("catalog"); setCatalogSubView("artists"); } }, "Ver todos os Artistas")
              ),
              React.createElement(
                "div",
                { className: "pm-grid" },
                homeSections.new_artists.slice(0, 6).map((a) =>
                  React.createElement(
                    "div",
                    { key: a.name, className: "pm-card", style: { cursor: "pointer" }, onClick: () => openArtist(a.name) },
                    React.createElement("img", { src: a.cover || FALLBACK_COVER, alt: a.name, className: "pm-cover", onError: (e) => { e.target.src = FALLBACK_COVER; } }),
                    React.createElement("div", { className: "pm-card-title" }, a.name),
                    React.createElement("div", { className: "pm-card-sub" }, a.track_count + " faixas disponíveis")
                  )
                )
              )
            ),

          // 6. Descubra por Gênero
          musicCategories.length > 0 &&
            React.createElement(
              "div",
              { style: { marginBottom: 24 } },
              React.createElement("h2", { style: { fontFamily: "var(--pm-font-display)", marginBottom: 12 } }, "Descubra por Gênero"),
              React.createElement(
                "div",
                { className: "pm-chips" },
                musicCategories.map((mc) =>
                  React.createElement("button", { key: "hg-" + mc, className: "pm-chip", onClick: () => { setTab("catalog"); setCatalogSubView("tracks"); setActiveMusicCat(mc); setQuery(mc); loadMusic(mc, 1, false); } }, mc)
                )
              )
            ),

          // 7. Mais Reproduzidas no Polaris (real internal data)
          homeSections && homeSections.most_played && homeSections.most_played.length > 0 &&
            React.createElement(
              "div",
              { style: { marginBottom: 24 } },
              React.createElement("h2", { style: { fontFamily: "var(--pm-font-display)", marginBottom: 12 } }, "Mais Reproduzidas no Polaris"),
              React.createElement(
                "div",
                { className: "pm-grid" },
                homeSections.most_played.slice(0, 6).map((entry) => {
                  const t = entry.item;
                  return React.createElement(
                    "div",
                    { key: "mp-" + t.id, className: "pm-card" },
                    React.createElement("div", { className: "pm-card-title" }, t.title),
                    React.createElement("div", { className: "pm-card-sub" }, (t.artist || "") + " • " + entry.plays + " execuções"),
                    t.stream_url && React.createElement("button", { className: "pm-btn", onClick: () => store.playTrack(t, [t]) }, "▶ Tocar")
                  );
                })
              )
            ),

          // 8. Continue Ouvindo
          (library.history || []).length > 0 &&
            React.createElement(
              "div",
              { style: { marginBottom: 24 } },
              React.createElement("h2", { style: { fontFamily: "var(--pm-font-display)", marginBottom: 12 } }, "Continue Ouvindo"),
              React.createElement(
                "div",
                { className: "pm-grid" },
                library.history.slice(0, 4).map((h, i) =>
                  React.createElement(
                    "div",
                    { key: (h.id || i) + "-" + i, className: "pm-card" },
                    React.createElement("div", { className: "pm-card-title" }, h.title || h.name),
                    React.createElement("div", { className: "pm-card-sub" }, h.artist || h.category || ""),
                    h.stream_url && React.createElement("button", { className: "pm-btn", onClick: () => (h.type === "radio" ? store.playStation(h) : store.playTrack(h, library.history)) }, "▶ Retomar")
                  )
                )
              )
            ),

          // 8b. Recomendações Personalizadas
          homeSections && homeSections.recommendations && homeSections.recommendations.length > 0 &&
            React.createElement(
              "div",
              { style: { marginBottom: 24 } },
              React.createElement("h2", { style: { fontFamily: "var(--pm-font-display)", marginBottom: 12 } }, "Recomendações Personalizadas"),
              React.createElement(
                "div",
                { className: "pm-grid" },
                homeSections.recommendations.slice(0, 6).map((t) =>
                  React.createElement(
                    "div",
                    { key: "rec-" + t.id, className: "pm-card" },
                    React.createElement("img", { src: safeCover(t.cover), alt: t.title, className: "pm-cover", onError: (e) => handleCoverError(e, t.cover) }),
                    React.createElement("div", { className: "pm-card-title" }, t.title),
                    React.createElement("div", { className: "pm-card-sub", style: { cursor: "pointer" }, onClick: () => openArtist(t.artist) }, t.artist),
                    React.createElement("button", { className: "pm-btn", onClick: () => store.playTrack(t, homeSections.recommendations) }, "▶ Tocar")
                  )
                )
              )
            ),

          // 9. Explorar Todo o Catálogo
          React.createElement(
            "div",
            { style: { display: "flex", justifyContent: "space-between", alignItems: "center", marginBottom: 14 } },
            React.createElement("h2", { style: { fontFamily: "var(--pm-font-display)", margin: 0 } }, "Explorar Todo o Catálogo"),
            React.createElement("button", { className: "pm-btn pm-btn-ghost", onClick: () => { setTab("catalog"); setCatalogSubView("tracks"); } }, "Abrir Catálogo Completo")
          ),
          React.createElement(
            "div",
            { className: "pm-grid" },
            tracks.slice(0, 12).map((t) =>
              React.createElement(
                "div",
                { key: t.id, className: "pm-card" },
                React.createElement("img", { src: t.cover || FALLBACK_COVER, alt: t.title, className: "pm-cover", onError: (e) => { e.target.src = FALLBACK_COVER; } }),
                React.createElement("div", { className: "pm-card-title", title: t.title }, t.title),
                React.createElement("div", { className: "pm-card-sub", style: { cursor: "pointer" }, onClick: () => openArtist(t.artist) }, t.artist + " • " + t.album),
                React.createElement("span", { className: "pm-badge" }, (t.content_type || "Música completa") + (t.source_label ? " • " + t.source_label : "")),
                React.createElement("button", { className: "pm-btn", onClick: () => store.playTrack(t, tracks) }, "▶ Tocar")
              )
            )
          )
        ),

      // TAB: CATALOG (Tracks, Artists Directory & Artist Detail)
      tab === "catalog" &&
        React.createElement(
          "div",
          null,
          React.createElement(
            "div",
            { className: "pm-chips", style: { marginBottom: 16 } },
            React.createElement("button", { className: "pm-chip" + (catalogSubView === "tracks" ? " active" : ""), onClick: () => setCatalogSubView("tracks") }, "Músicas & Gêneros"),
            React.createElement("button", { className: "pm-chip" + (catalogSubView === "artists" ? " active" : ""), onClick: () => setCatalogSubView("artists") }, "Central de Artistas"),
            React.createElement("button", { className: "pm-chip" + (catalogSubView === "albums" ? " active" : ""), onClick: () => setCatalogSubView("albums") }, "Álbuns"),
            selectedArtist && React.createElement("button", { className: "pm-chip" + (catalogSubView === "artist_detail" ? " active" : ""), onClick: () => setCatalogSubView("artist_detail") }, "Artista: " + selectedArtist.name)
          ),

          catalogSubView === "albums" &&
            React.createElement(
              "div",
              null,
              React.createElement(
                "div",
                { className: "pm-chips" },
                [["all", "Todos"], ["album", "Álbuns"], ["live", "Ao Vivo"], ["deluxe", "Edições Especiais"], ["ep", "EPs"], ["single", "Singles"]].map(([tp, lbl]) =>
                  React.createElement("button", { key: tp, className: "pm-chip" + (albumType === tp ? " active" : ""), onClick: () => { setAlbumType(tp); loadAlbums(query, tp); } }, lbl)
                )
              ),
              React.createElement(
                "div",
                { className: "pm-grid" },
                albumsList.map((alb) =>
                  React.createElement(
                    "div",
                    { key: alb.name + "-" + alb.artist, className: "pm-card" },
                    React.createElement("img", { src: safeCover(alb.cover), alt: alb.name, className: "pm-cover", onError: (e) => handleCoverError(e, alb.cover) }),
                    React.createElement("div", { className: "pm-card-title" }, alb.name),
                    React.createElement("div", { className: "pm-card-sub", style: { cursor: "pointer" }, onClick: () => openArtist(alb.artist) }, alb.artist + (alb.year ? " (" + alb.year + ")" : "")),
                    React.createElement("span", { className: "pm-badge" }, (alb.edition_type || "album").toUpperCase() + " • " + (alb.tracks || []).length + " faixas"),
                    (alb.tracks || []).length > 0 && React.createElement("button", { className: "pm-btn", onClick: () => store.playTrack(alb.tracks[0], alb.tracks) }, "▶ Tocar Álbum")
                  )
                )
              )
            ),

          catalogSubView === "artists" &&
            React.createElement(
              "div",
              null,
              React.createElement(
                "div",
                { className: "pm-chips" },
                [["all", "Todos"], ["br", "Artistas Brasileiros"], ["intl", "Internacionais"]].map(([orig, lbl]) =>
                  React.createElement("button", { key: orig, className: "pm-chip" + (artistOrigin === orig ? " active" : ""), onClick: () => { setArtistOrigin(orig); loadArtists(query, artistLetter, orig, artistSort); } }, lbl)
                ),
                [["name", "Ordenar: A-Z"], ["tracks", "Ordenar: Mais Faixas"]].map(([srt, lbl]) =>
                  React.createElement("button", { key: srt, className: "pm-chip" + (artistSort === srt ? " active" : ""), onClick: () => { setArtistSort(srt); loadArtists(query, artistLetter, artistOrigin, srt); } }, lbl)
                )
              ),
              React.createElement(
                "div",
                { className: "pm-chips" },
                ["", ..."ABCDEFGHIJKLMNOPQRSTUVWXYZ".split("")].map((ltr) =>
                  React.createElement("button", { key: ltr || "ALL", className: "pm-chip" + (artistLetter === ltr ? " active" : ""), onClick: () => { setArtistLetter(ltr); loadArtists(query, ltr, artistOrigin); } }, ltr || "Todos")
                )
              ),
              React.createElement(
                "div",
                { className: "pm-grid" },
                artistsList.map((a) =>
                  React.createElement(
                    "div",
                    { key: a.name, className: "pm-card", style: { cursor: "pointer" }, onClick: () => openArtist(a.name) },
                    React.createElement("img", { src: a.cover || FALLBACK_COVER, alt: a.name, className: "pm-cover", onError: (e) => { e.target.src = FALLBACK_COVER; } }),
                    React.createElement("div", { className: "pm-card-title" }, a.name),
                    React.createElement("div", { className: "pm-card-sub" }, a.track_count + " faixas • " + (a.genres || []).slice(0, 2).join(", "))
                  )
                )
              )
            ),

          catalogSubView === "artist_detail" && selectedArtist &&
            React.createElement(
              "div",
              null,
              React.createElement(
                "div",
                { className: "pm-header", style: { marginBottom: 20 } },
                React.createElement("div", { style: { display: "flex", alignItems: "center", gap: 16 } },
                  React.createElement("img", { src: selectedArtist.cover || FALLBACK_COVER, alt: selectedArtist.name, className: "pm-mini-cover", style: { width: 72, height: 72 }, onError: (e) => { e.target.src = FALLBACK_COVER; } }),
                  React.createElement("div", null,
                    React.createElement("h2", { style: { margin: 0, fontFamily: "var(--pm-font-display)" } }, selectedArtist.name),
                    React.createElement("p", { style: { margin: "4px 0 0", color: "var(--pm-text-muted)" } }, (selectedArtist.genres || []).join(" • ") + " • " + (selectedArtist.tracks || []).length + " faixas • Discografia: " + (selectedArtist.discography_status || "verificada"))
                  )
                ),
                React.createElement(
                  "div",
                  { style: { display: "flex", gap: 8 } },
                  React.createElement(
                    "button",
                    {
                      className: "pm-btn pm-btn-ghost",
                      onClick: () => toggleFavorite("artist", { id: "art-" + selectedArtist.name, name: selectedArtist.name, cover: selectedArtist.cover }),
                    },
                    favArtistIds.has("art-" + selectedArtist.name) ? "❤️ Artista Favorito" : "🤍 Favoritar Artista"
                  ),
                  React.createElement(
                    "button",
                    {
                      className: "pm-btn pm-btn-ghost",
                      onClick: () => { setTab("video"); setQuery(selectedArtist.name); loadVideos(selectedArtist.name, "all"); },
                    },
                    "🎬 Vídeos"
                  ),
                  React.createElement("button", { className: "pm-btn pm-btn-ghost", onClick: () => setCatalogSubView("artists") }, "← Voltar aos Artistas")
                )
              ),
              (selectedArtist.albums || []).length > 0 &&
                React.createElement(
                  "div",
                  { style: { marginBottom: 20 } },
                  React.createElement("h3", null, "Álbuns (" + selectedArtist.albums.length + ")"),
                  React.createElement(
                    "div",
                    { className: "pm-grid" },
                    selectedArtist.albums.map((alb) =>
                      React.createElement(
                        "div",
                        { key: alb.name, className: "pm-card" },
                        React.createElement("img", { src: safeCover(alb.cover), alt: alb.name, className: "pm-cover", onError: (e) => handleCoverError(e, alb.cover) }),
                        React.createElement("div", { className: "pm-card-title" }, alb.name),
                        React.createElement("div", { className: "pm-card-sub" }, (alb.tracks || []).length + " faixas" + (alb.release_date ? " • " + alb.release_date : "")),
                        (alb.tracks || []).length > 0 && React.createElement("button", { className: "pm-btn", onClick: () => store.playTrack(alb.tracks[0], alb.tracks) }, "▶ Tocar Álbum")
                      )
                    )
                  )
                ),
              (selectedArtist.singles || []).length > 0 &&
                React.createElement(
                  "div",
                  { style: { marginBottom: 20 } },
                  React.createElement("h3", null, "Singles (" + selectedArtist.singles.length + ")"),
                  React.createElement(
                    "div",
                    { className: "pm-grid" },
                    selectedArtist.singles.map((t) =>
                      React.createElement(
                        "div",
                        { key: "sg-" + t.id, className: "pm-card" },
                        React.createElement("div", { className: "pm-card-title" }, t.title),
                        React.createElement("div", { className: "pm-card-sub" }, t.release_date || "Single"),
                        React.createElement("button", { className: "pm-btn", onClick: () => store.playTrack(t, selectedArtist.singles) }, "▶ Tocar")
                      )
                    )
                  )
                ),
              (selectedArtist.videos || []).length > 0 &&
                React.createElement(
                  "div",
                  { style: { marginBottom: 20 } },
                  React.createElement("h3", null, "Vídeos de " + selectedArtist.name + " (" + selectedArtist.videos.length + ")"),
                  React.createElement(
                    "div",
                    { className: "pm-grid" },
                    selectedArtist.videos.slice(0, 6).map((v) =>
                      React.createElement(
                        "div",
                        { key: "av-" + v.video_id, className: "pm-card" },
                        React.createElement("img", { src: safeCover(v.thumbnail), alt: v.title, className: "pm-cover", onError: (e) => handleCoverError(e, v.thumbnail) }),
                        React.createElement("div", { className: "pm-card-title", title: v.title }, v.title),
                        React.createElement("div", { className: "pm-card-sub" }, v.channel),
                        React.createElement("button", { className: "pm-btn", onClick: () => { setTab("video"); setVideos(selectedArtist.videos); playVideoSynced(v); } }, "🎬 Assistir")
                      )
                    )
                  )
                ),
              (selectedArtist.collaborations || []).length > 0 &&
                React.createElement(
                  "div",
                  { style: { marginBottom: 20 } },
                  React.createElement("h3", null, "Participações e Colaborações (" + selectedArtist.collaborations.length + ")"),
                  React.createElement(
                    "div",
                    { className: "pm-grid" },
                    selectedArtist.collaborations.slice(0, 6).map((t) =>
                      React.createElement(
                        "div",
                        { key: "col-" + t.id, className: "pm-card" },
                        React.createElement("div", { className: "pm-card-title" }, t.title),
                        React.createElement("div", { className: "pm-card-sub", style: { cursor: "pointer" }, onClick: () => openArtist(t.artist) }, t.artist),
                        React.createElement("button", { className: "pm-btn", onClick: () => store.playTrack(t, selectedArtist.collaborations) }, "▶ Tocar")
                      )
                    )
                  )
                ),
              React.createElement("h3", null, "Todas as Músicas (" + (selectedArtist.tracks || []).length + ")"),
              React.createElement(
                "div",
                { className: "pm-grid" },
                (selectedArtist.tracks || []).map((t) =>
                  React.createElement(
                    "div",
                    { key: t.id, className: "pm-card" },
                    React.createElement("img", { src: safeCover(t.cover), alt: t.title, className: "pm-cover", onError: (e) => handleCoverError(e, t.cover) }),
                    React.createElement("div", { className: "pm-card-title" }, t.title),
                    React.createElement("div", { className: "pm-card-sub" }, t.album + (t.release_date ? " (" + t.release_date + ")" : "")),
                    React.createElement("span", { className: "pm-badge" }, (t.content_type || "Música completa") + (t.source_label ? " • " + t.source_label : "")),
                    React.createElement("button", { className: "pm-btn", onClick: () => store.playTrack(t, selectedArtist.tracks) }, "▶ Tocar")
                  )
                )
              )
            ),

          catalogSubView === "tracks" &&
            React.createElement(
              "div",
              null,
              smartResults && smartResults.artists && smartResults.artists.length > 0 &&
                React.createElement(
                  "div",
                  { style: { marginBottom: 20 } },
                  React.createElement("h3", null, "Artistas Encontrados"),
                  React.createElement(
                    "div",
                    { className: "pm-chips" },
                    smartResults.artists.map((a) =>
                      React.createElement("button", { key: a.name, className: "pm-chip", onClick: () => openArtist(a.name) }, a.name + " (" + a.track_count + ")")
                    )
                  )
                ),
              React.createElement("h2", { style: { fontFamily: "var(--pm-font-display)", marginBottom: 14 } }, "Catálogo Musical"),
              musicCategories.length > 0 &&
            React.createElement(
              "div",
              { className: "pm-chips" },
              musicCategories.map((mc) =>
                React.createElement(
                  "button",
                  {
                    key: mc,
                    className: "pm-chip" + (activeMusicCat === mc ? " active" : ""),
                    onClick: () => { setActiveMusicCat(mc); setQuery(mc); loadMusic(mc, 1, false); },
                  },
                  mc
                )
              )
            ),
          React.createElement(
            "div",
            { className: "pm-grid" },
            tracks.map((t) =>
              React.createElement(
                "div",
                { key: t.id, className: "pm-card" },
                React.createElement("img", { src: t.cover || FALLBACK_COVER, alt: t.title, className: "pm-cover", onError: (e) => { e.target.src = FALLBACK_COVER; } }),
                React.createElement("div", { className: "pm-card-title", title: t.title }, t.title),
                React.createElement("div", { className: "pm-card-sub", style: { cursor: "pointer" }, onClick: () => openArtist(t.artist) }, t.artist + " • " + t.album),
                React.createElement("span", { className: "pm-badge" + (t.content_type === "Indisponível na região" ? " pm-badge-planned" : "") }, (t.content_type || (t.is_preview ? "Prévia oficial (30s)" : "Música completa")) + (t.source_label ? " • " + t.source_label : "")),
                React.createElement(
                  "div",
                  { className: "pm-card-actions" },
                  React.createElement("button", { className: "pm-btn", style: { flex: 1 }, disabled: t.available === false || t.content_type === "Indisponível na região", onClick: () => store.playTrack(t, tracks) }, (t.available === false || t.content_type === "Indisponível na região") ? "Indisponível" : "▶ Tocar"),
                  React.createElement(
                    "button",
                    {
                      className: "pm-btn pm-btn-ghost",
                      disabled: !t.download_allowed,
                      title: t.download_allowed ? "Download autorizado" : (t.download_reason || "Download não permitido para esta origem"),
                      onClick: () => startAuthorizedDownload(t),
                    },
                    t.download_allowed ? "⬇" : "🔒"
                  ),
                  React.createElement(
                    "button",
                    { className: "pm-btn pm-btn-ghost", onClick: () => openVideoForTrack(t), title: "Localizar videoclipe" },
                    "🎬"
                  ),
                  React.createElement(
                    "button",
                    { className: "pm-btn pm-btn-ghost", onClick: () => addTrackToFirstPlaylist(t), title: "Adicionar à playlist" },
                    "➕"
                  ),
                  React.createElement(
                    "button",
                    { className: "pm-btn pm-btn-ghost", onClick: () => toggleFavorite("track", t), title: "Favoritar" },
                    favTrackIds.has(t.id) ? "❤️" : "🤍"
                  )
                )
              )
            )
          ),
          hasMoreMusic &&
            React.createElement(
              "div",
              { style: { textAlign: "center", marginTop: 18 } },
              React.createElement("button", { className: "pm-btn pm-btn-ghost", onClick: () => loadMusic(query, musicPage + 1, true) }, "Carregar mais músicas")
            ),
            React.createElement(
              "form",
              { onSubmit: submitIndie, className: "pm-card", style: { marginTop: 28, maxWidth: 560 } },
              React.createElement("h3", { style: { margin: 0 } }, "Enviar Música Própria / Independente Autorizada"),
              React.createElement("input", { className: "pm-input", placeholder: "Título da música", value: indieForm.title, onChange: (e) => setIndieForm({ ...indieForm, title: e.target.value }), required: true }),
              React.createElement("input", { className: "pm-input", placeholder: "Artista", value: indieForm.artist, onChange: (e) => setIndieForm({ ...indieForm, artist: e.target.value }), required: true }),
              React.createElement("input", { className: "pm-input", placeholder: "URL do áudio (HTTPS autorizado)", value: indieForm.stream_url, onChange: (e) => setIndieForm({ ...indieForm, stream_url: e.target.value }), required: true }),
              React.createElement(
                "label",
                { style: { fontSize: "0.82rem", display: "flex", gap: 8, alignItems: "center" } },
                React.createElement("input", { type: "checkbox", checked: indieForm.authorized, onChange: (e) => setIndieForm({ ...indieForm, authorized: e.target.checked }) }),
                "Declaro possuir autorização legal para distribuição desta faixa."
              ),
              React.createElement("button", { type: "submit", className: "pm-btn" }, "Publicar no Catálogo"),
              indieMsg && React.createElement("p", { style: { margin: 0, fontSize: "0.85rem", color: "var(--pm-accent)" } }, indieMsg)
            )
          )
        ),

      // TAB: RADIO NETWORK
      tab === "radio" &&
        React.createElement(
          "div",
          null,
          React.createElement(
            "div",
            { className: "pm-chips" },
            categories.map((c) =>
              React.createElement(
                "button",
                {
                  key: c.id,
                  className: "pm-chip" + (activeCat === c.id ? " active" : ""),
                  onClick: () => { setActiveCat(c.id); loadStations(c.id, query); },
                },
                c.label
              )
            )
          ),
          React.createElement(
            "div",
            { className: "pm-grid" },
            stations.map((s) =>
              React.createElement(
                "div",
                { key: s.id, className: "pm-card" },
                React.createElement("img", { src: s.favicon || FALLBACK_COVER, alt: s.name, className: "pm-cover", onError: (e) => { e.target.src = FALLBACK_COVER; } }),
                React.createElement("div", { className: "pm-card-title", title: s.name }, s.name),
                React.createElement("div", { className: "pm-card-sub" }, s.category + " • " + s.country + " • " + s.bitrate + "kbps"),
                React.createElement("span", { className: "pm-badge pm-badge-live" }, "AO VIVO"),
                React.createElement(
                  "div",
                  { className: "pm-card-actions" },
                  React.createElement("button", { className: "pm-btn", style: { flex: 1 }, onClick: () => store.playStation(s) }, "📻 Sintonizar"),
                  React.createElement(
                    "button",
                    { className: "pm-btn pm-btn-ghost", onClick: () => toggleFavorite("station", s) },
                    favStationIds.has(s.id) ? "❤️" : "🤍"
                  )
                )
              )
            )
          )
        ),

      // TAB: OWN STATIONS
      tab === "own" &&
        React.createElement(
          "div",
          null,
          React.createElement("h2", { style: { fontFamily: "var(--pm-font-display)" } }, "Emissoras Próprias — Macedo Stars"),
          React.createElement(
            "div",
            { className: "pm-grid", style: { marginBottom: 24 } },
            ownStations.map((st) =>
              React.createElement(
                "div",
                { key: st.id, className: "pm-card", style: { borderTop: "4px solid " + (st.visual_color || "#38bdf8") } },
                React.createElement("div", { className: "pm-card-title" }, st.name),
                React.createElement("div", { className: "pm-card-sub" }, st.slogan),
                React.createElement(
                  "span",
                  { className: "pm-badge " + (st.stream_status === "planned" ? "pm-badge-planned" : "pm-badge-live") },
                  st.stream_status === "planned" ? "Planejado (Sem servidor ativo)" : "Configurado"
                ),
                React.createElement("div", { className: "pm-card-sub" }, "Audiência: " + (st.audience ? st.audience.status : "Planejado"))
              )
            )
          ),
          React.createElement(
            "form",
            { onSubmit: submitOwnStation, className: "pm-card", style: { maxWidth: 520 } },
            React.createElement("h3", { style: { margin: 0 } }, "Cadastrar Nova Emissora Própria"),
            React.createElement("input", { className: "pm-input", placeholder: "Nome da Emissora", value: ownForm.name, onChange: (e) => setOwnForm({ ...ownForm, name: e.target.value }), required: true }),
            React.createElement("input", { className: "pm-input", placeholder: "Slogan", value: ownForm.slogan, onChange: (e) => setOwnForm({ ...ownForm, slogan: e.target.value }) }),
            React.createElement("input", { className: "pm-input", placeholder: "URL de Stream (opcional — deixe vazio se planejada)", value: ownForm.stream_url, onChange: (e) => setOwnForm({ ...ownForm, stream_url: e.target.value }) }),
            React.createElement("button", { type: "submit", className: "pm-btn" }, "Salvar Emissora"),
            ownMsg && React.createElement("p", { style: { margin: 0, color: "var(--pm-accent)" } }, ownMsg)
          )
        ),

      // TAB: LIBRARY (2.0 Playlists, Artists, Tracks, Stations & Downloads)
      tab === "library" &&
        React.createElement(
          "div",
          null,
          React.createElement("h2", { style: { fontFamily: "var(--pm-font-display)" } }, "Minha Biblioteca"),
          React.createElement(
            "form",
            { onSubmit: createPlaylist, className: "pm-card", style: { marginBottom: 20, maxWidth: 520 } },
            React.createElement("h3", { style: { margin: 0 } }, "Criar Nova Playlist"),
            React.createElement("input", { className: "pm-input", placeholder: "Nome da playlist", value: newPlaylistName, onChange: (e) => setNewPlaylistName(e.target.value), required: true }),
            React.createElement(
              "label",
              { style: { fontSize: "0.82rem", display: "flex", gap: 8, alignItems: "center" } },
              React.createElement("input", { type: "checkbox", checked: newPlaylistPublic, onChange: (e) => setNewPlaylistPublic(e.target.checked) }),
              "Playlist pública"
            ),
            React.createElement("button", { type: "submit", className: "pm-btn" }, "Criar Playlist")
          ),
          React.createElement("h3", null, "Playlists Pessoais (" + (library.playlists || []).length + ")"),
          React.createElement(
            "div",
            { className: "pm-grid", style: { marginBottom: 20 } },
            (library.playlists || []).map((pl) =>
              React.createElement(
                "div",
                { key: pl.id, className: "pm-card" },
                React.createElement("div", { className: "pm-card-title" }, pl.name),
                React.createElement("div", { className: "pm-card-sub" }, (pl.tracks || []).length + " faixas • " + (pl.public ? "Pública" : "Privada")),
                React.createElement(
                  "div",
                  { className: "pm-card-actions" },
                  (pl.tracks || []).length > 0 && React.createElement("button", { className: "pm-btn", onClick: () => store.playTrack(pl.tracks[0], pl.tracks) }, "▶ Tocar"),
                  React.createElement("button", { className: "pm-btn pm-btn-ghost", onClick: () => deletePlaylist(pl.id) }, "Excluir")
                )
              )
            )
          ),
          (library.favorites_artists || []).length > 0 &&
            React.createElement(
              "div",
              { style: { marginBottom: 20 } },
              React.createElement("h3", null, "Artistas Favoritos (" + library.favorites_artists.length + ")"),
              React.createElement(
                "div",
                { className: "pm-chips" },
                library.favorites_artists.map((a) =>
                  React.createElement("button", { key: a.id, className: "pm-chip", onClick: () => openArtist(a.name) }, a.name)
                )
              )
            ),
          React.createElement("h3", null, "Músicas Favoritas (" + (library.favorites_tracks || []).length + ")"),
          React.createElement(
            "div",
            { className: "pm-grid", style: { marginBottom: 20 } },
            (library.favorites_tracks || []).map((t) =>
              React.createElement(
                "div",
                { key: t.id, className: "pm-card" },
                React.createElement("div", { className: "pm-card-title" }, t.title),
                React.createElement("div", { className: "pm-card-sub" }, t.artist),
                React.createElement("button", { className: "pm-btn", onClick: () => store.playTrack(t, library.favorites_tracks) }, "▶ Tocar")
              )
            )
          ),
          React.createElement("h3", null, "Rádios Favoritas (" + (library.favorites_stations || []).length + ")"),
          React.createElement(
            "div",
            { className: "pm-grid" },
            (library.favorites_stations || []).map((s) =>
              React.createElement(
                "div",
                { key: s.id, className: "pm-card" },
                React.createElement("div", { className: "pm-card-title" }, s.name),
                React.createElement("button", { className: "pm-btn", onClick: () => store.playStation(s) }, "📻 Sintonizar")
              )
            )
          )
        ),

      // TAB: POLARIS MUSIC VIDEO 2.0
      tab === "video" &&
        React.createElement(
          "div",
          null,
          React.createElement("h2", { style: { fontFamily: "var(--pm-font-display)", marginBottom: 10 } }, "Polaris Music Vídeos 2.0"),
          React.createElement(
            "div",
            { className: "pm-chips" },
            [["all", "Todos"], ["oficial", "Oficiais"], ["ao_vivo", "Ao Vivo"], ["acustico", "Acústicos"], ["lyric_video", "Lyric Videos"]].map(([fmt, lbl]) =>
              React.createElement("button", { key: fmt, className: "pm-chip" + (videoFormat === fmt ? " active" : ""), onClick: () => { setVideoFormat(fmt); loadVideos(query, fmt); } }, lbl)
            )
          ),
          !videoKeyConfigured &&
            React.createElement(
              "div",
              { className: "pm-card", style: { marginBottom: 16, borderColor: "#f59e0b" } },
              React.createElement("div", { className: "pm-card-title" }, "API do YouTube não configurada no servidor"),
              React.createElement("div", { className: "pm-card-sub", style: { whiteSpace: "normal" } }, videoMsg || "Configure a variável de ambiente YOUTUBE_API_KEY no servidor para habilitar a pesquisa dinâmica de videoclipes oficiais.")
            ),
          videoKeyConfigured && videoMsg && React.createElement("p", { style: { fontSize: "0.85rem", color: "var(--pm-text-muted)", marginBottom: 14 } }, videoMsg),
          activeVideo &&
            React.createElement(
              "div",
              { className: "pm-card", style: { marginBottom: 20 } },
              React.createElement(
                "div",
                { className: "pm-video-wrapper" },
                React.createElement("iframe", {
                  src: "https://www.youtube.com/embed/" + encodeURIComponent(activeVideo.video_id) + "?enablejsapi=1&rel=0",
                  title: activeVideo.title,
                  allow: "accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture",
                  allowFullScreen: true,
                })
              ),
              React.createElement("div", { className: "pm-card-title", style: { marginTop: 10 } }, activeVideo.title),
              React.createElement("div", { className: "pm-card-sub" }, activeVideo.channel + " • " + activeVideo.source + (activeVideo.is_official_channel ? " • Canal Oficial" : "")),
              React.createElement(
                "div",
                { style: { display: "flex", flexWrap: "wrap", gap: 8, marginTop: 8 } },
                videos.length > 1 && React.createElement("button", { className: "pm-btn", onClick: nextVideo }, "⏭ Próximo Vídeo"),
                React.createElement("button", { className: "pm-btn pm-btn-ghost", onClick: () => { setActiveVideo(null); setTab("catalog"); } }, "Voltar ao Modo Música")
              )
            ),
          React.createElement(
            "div",
            { className: "pm-grid" },
            videos.map((v) =>
              React.createElement(
                "div",
                { key: v.video_id, className: "pm-card" },
                React.createElement("img", { src: safeCover(v.thumbnail), alt: v.title, className: "pm-cover", onError: (e) => handleCoverError(e, v.thumbnail) }),
                React.createElement("div", { className: "pm-card-title", title: v.title }, v.title),
                React.createElement("div", { className: "pm-card-sub" }, v.channel),
                React.createElement("span", { className: "pm-badge" }, (v.classification_label || (v.format_type || "oficial").toUpperCase()) + " • " + v.source),
                React.createElement("button", { className: "pm-btn", onClick: () => playVideoSynced(v) }, "🎬 Assistir")
              )
            )
          )
        ),

      // TAB: MEUS DOWNLOADS
      tab === "downloads" &&
        React.createElement(
          "div",
          null,
          React.createElement("h2", { style: { fontFamily: "var(--pm-font-display)", marginBottom: 12 } }, "Meus Downloads (Somente Conteúdo Autorizado)"),
          !downloads.length && React.createElement("p", { style: { color: "var(--pm-text-muted)" } }, "Nenhum download iniciado. Clique em ⬇ nas faixas autorizadas do catálogo para baixar."),
          React.createElement(
            "div",
            { className: "pm-grid" },
            downloads.map((d) =>
              React.createElement(
                "div",
                { key: d.id, className: "pm-card" },
                React.createElement("div", { className: "pm-card-title" }, d.track.title),
                React.createElement("div", { className: "pm-card-sub" }, d.track.artist + " • " + (d.track.source_label || d.track.source)),
                React.createElement("span", { className: "pm-badge" }, d.status.toUpperCase() + " (" + d.progress + "%)"),
                d.error && React.createElement("div", { style: { color: "#ef4444", fontSize: "0.8rem" } }, d.error),
                React.createElement(
                  "div",
                  { className: "pm-card-actions" },
                  d.status === "falhou" && React.createElement("button", { className: "pm-btn", onClick: () => startAuthorizedDownload(d.track) }, "Tentar Novamente"),
                  React.createElement("button", { className: "pm-btn pm-btn-ghost", onClick: () => setDownloads((prev) => prev.filter((x) => x.id !== d.id)) }, "Remover")
                )
              )
            )
          )
        ),

      // TAB: ECOSYSTEM & BUSINESS
      tab === "ecosystem" &&
        React.createElement(
          "div",
          { className: "pm-grid" },
          [
            ["Plano Gratuito", "Acesso completo ao catálogo autorizado e rádios abertas."],
            ["Planos Premium (Futuro)", "Estrutura preparada para integração financeira homologada."],
            ["Polaris Intelligence", "Hook preparado para recomendações por IA."],
            ["Polaris Studio & Revenue", "Monetização de emissoras próprias e artistas independentes."],
            ["Polaris Account, Play & Social", "Identidade unificada e compartilhamento social."],
          ].map(([title, desc]) =>
            React.createElement(
              "div",
              { key: title, className: "pm-card" },
              React.createElement("div", { className: "pm-card-title" }, title),
              React.createElement("div", { className: "pm-card-sub", style: { whiteSpace: "normal" } }, desc)
            )
          )
        )
    );
  }

  global.PolarisMusicView = PolarisMusicView;
  global.PolarisMusicMiniPlayer = PolarisMusicMiniPlayer;
})(window);

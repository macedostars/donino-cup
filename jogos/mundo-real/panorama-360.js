// Geo-Game 360 (Fase 3 + Fase 4): viewport 360° - olhar ao redor
// arrastando o mouse/dedo, dentro de uma esfera com uma textura
// equirretangular por dentro. Fonte da textura pode ser o placeholder
// (gerarTexturaPlaceholder360, sem câmera vinculada por perto) OU um
// <video> real tocando o stream HLS da própria câmera vinculada do
// jogador (Fase 4, ligado em jogos/mundo-real/index.html via
// atualizarTextura(videoElement)). Mecanismo isolado do resto do jogo de
// propósito: outros jogadores nunca veem o que aparece aqui, é sempre
// local ao navegador de quem abriu.

(function (window) {
  'use strict';

  /** Gera uma textura equirretangular neutra (céu/chão/horizonte) - nunca
   *  finge ser uma câmera real, sempre deixa claro que é prévia. */
  function gerarTexturaPlaceholder360() {
    const canvas = document.createElement('canvas');
    canvas.width = 2048;
    canvas.height = 1024;
    const ctx = canvas.getContext('2d');

    const gradCeu = ctx.createLinearGradient(0, 0, 0, canvas.height / 2);
    gradCeu.addColorStop(0, '#0a1a2e');
    gradCeu.addColorStop(1, '#274670');
    ctx.fillStyle = gradCeu;
    ctx.fillRect(0, 0, canvas.width, canvas.height / 2);

    const gradChao = ctx.createLinearGradient(0, canvas.height / 2, 0, canvas.height);
    gradChao.addColorStop(0, '#1c2b1c');
    gradChao.addColorStop(1, '#0d150d');
    ctx.fillStyle = gradChao;
    ctx.fillRect(0, canvas.height / 2, canvas.width, canvas.height / 2);

    ctx.strokeStyle = 'rgba(255,255,255,0.15)';
    ctx.lineWidth = 2;
    ctx.beginPath();
    ctx.moveTo(0, canvas.height / 2);
    ctx.lineTo(canvas.width, canvas.height / 2);
    ctx.stroke();

    ctx.fillStyle = 'rgba(255,255,255,0.8)';
    ctx.textAlign = 'center';
    ctx.font = 'bold 46px system-ui, sans-serif';
    ctx.fillText('Prévia do viewport 360°', canvas.width / 2, canvas.height / 2 - 36);
    ctx.font = '26px system-ui, sans-serif';
    ctx.fillStyle = 'rgba(255,255,255,0.6)';
    ctx.fillText('A câmera real da sua unidade entra na Fase 4', canvas.width / 2, canvas.height / 2 + 8);

    return canvas;
  }

  /** Abre o viewport 360° dentro de containerEl (arrastar com mouse/dedo
   *  pra olhar ao redor). textureSource é opcional - um <canvas> ou
   *  <img>/<video> equirretangular; sem ele, usa o placeholder. Devolve
   *  {destruir, atualizarTextura} - atualizarTextura(fonte) é o gancho
   *  que a Fase 4 vai usar pra trocar pela câmera real sem recriar a
   *  cena inteira. */
  function iniciarPanorama360(containerEl, textureSource) {
    const scene = new THREE.Scene();
    const camera = new THREE.PerspectiveCamera(75, containerEl.clientWidth / containerEl.clientHeight, 0.1, 1000);
    const renderer = new THREE.WebGLRenderer({ antialias: true });
    renderer.setSize(containerEl.clientWidth, containerEl.clientHeight);
    containerEl.appendChild(renderer.domElement);

    const geometry = new THREE.SphereGeometry(500, 60, 40);
    geometry.scale(-1, 1, 1); // câmera fica DENTRO da esfera, textura precisa ficar virada pra dentro
    // THREE.Texture generica (nao CanvasTexture) porque a fonte pode ser
    // um <canvas> estatico (placeholder, Fase 3) OU um <video> ao vivo
    // (stream real, Fase 4) - o loop de animacao abaixo marca
    // needsUpdate=true todo frame pros dois casos, sem precisar de tipo
    // de textura diferente por fonte.
    const texture = new THREE.Texture(textureSource || gerarTexturaPlaceholder360());
    texture.needsUpdate = true;
    const material = new THREE.MeshBasicMaterial({ map: texture });
    const sphere = new THREE.Mesh(geometry, material);
    scene.add(sphere);

    let lon = 0;
    let lat = 0;
    let arrastando = false;
    let lonInicial = 0;
    let latInicial = 0;
    let xInicial = 0;
    let yInicial = 0;

    function onDown(x, y) {
      arrastando = true;
      xInicial = x;
      yInicial = y;
      lonInicial = lon;
      latInicial = lat;
    }
    function onMove(x, y) {
      if (!arrastando) return;
      lon = (xInicial - x) * 0.15 + lonInicial;
      lat = Math.max(-85, Math.min(85, (y - yInicial) * 0.15 + latInicial));
    }
    function onUp() {
      arrastando = false;
    }
    function onMouseDown(e) { onDown(e.clientX, e.clientY); }
    function onMouseMove(e) { onMove(e.clientX, e.clientY); }
    function onTouchStart(e) { const t = e.touches[0]; if (t) onDown(t.clientX, t.clientY); }
    function onTouchMove(e) { const t = e.touches[0]; if (t) onMove(t.clientX, t.clientY); }

    renderer.domElement.addEventListener('mousedown', onMouseDown);
    window.addEventListener('mousemove', onMouseMove);
    window.addEventListener('mouseup', onUp);
    renderer.domElement.addEventListener('touchstart', onTouchStart, { passive: true });
    renderer.domElement.addEventListener('touchmove', onTouchMove, { passive: true });
    renderer.domElement.addEventListener('touchend', onUp);

    let animando = true;
    function animate() {
      if (!animando) return;
      requestAnimationFrame(animate);
      // Barato o bastante pra marcar sempre - necessario pro caso de
      // <video> ao vivo (cada frame decodificado precisa ser reenviado
      // pra GPU), inofensivo pro caso de canvas estatico.
      texture.needsUpdate = true;
      const phi = THREE.MathUtils.degToRad(90 - lat);
      const theta = THREE.MathUtils.degToRad(lon);
      const alvo = new THREE.Vector3(
        500 * Math.sin(phi) * Math.cos(theta),
        500 * Math.cos(phi),
        500 * Math.sin(phi) * Math.sin(theta)
      );
      camera.lookAt(alvo);
      renderer.render(scene, camera);
    }
    animate();

    function onResize() {
      camera.aspect = containerEl.clientWidth / containerEl.clientHeight;
      camera.updateProjectionMatrix();
      renderer.setSize(containerEl.clientWidth, containerEl.clientHeight);
    }
    window.addEventListener('resize', onResize);

    return {
      /** Rotaciona programaticamente (usado no teste automatizado, sem precisar simular arrasto real). */
      olharPara(novoLon, novoLat) {
        lon = novoLon;
        lat = Math.max(-85, Math.min(85, novoLat));
      },
      atualizarTextura(fonte) {
        texture.image = fonte;
        texture.needsUpdate = true;
      },
      destruir() {
        animando = false;
        window.removeEventListener('mousemove', onMouseMove);
        window.removeEventListener('mouseup', onUp);
        window.removeEventListener('resize', onResize);
        renderer.domElement.removeEventListener('mousedown', onMouseDown);
        renderer.domElement.removeEventListener('touchstart', onTouchStart);
        renderer.domElement.removeEventListener('touchmove', onTouchMove);
        renderer.domElement.removeEventListener('touchend', onUp);
        containerEl.removeChild(renderer.domElement);
        geometry.dispose();
        material.dispose();
        texture.dispose();
        renderer.dispose();
      },
    };
  }

  window.Panorama360 = { iniciarPanorama360, gerarTexturaPlaceholder360 };
})(window);

import * as THREE from "three";
import { OrbitControls } from "three/addons/controls/OrbitControls.js";
import { GLTFLoader } from "three/addons/loaders/GLTFLoader.js";

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content ?? "";
const appBasePath = document.querySelector('meta[name="app-base-path"]')?.content ?? "";
const appUrl = (path) => `${appBasePath}/${path.replace(/^\/+/, "")}`;

async function postJson(url, payload) {
  const response = await fetch(url, {
    method: "POST",
    headers: {
      "Content-Type": "application/json",
      "X-CSRF-Token": csrfToken(),
    },
    body: JSON.stringify(payload),
  });
  const data = await response.json().catch(() => ({}));
  if (!response.ok) throw new Error(data.error || `La solicitud falló (HTTP ${response.status}).`);
  return data;
}

function initializeMenu() {
  const toggle = document.querySelector("#menu-toggle");
  const nav = document.querySelector("#site-nav");
  toggle?.addEventListener("click", () => {
    const expanded = toggle.getAttribute("aria-expanded") === "true";
    toggle.setAttribute("aria-expanded", String(!expanded));
    nav?.classList.toggle("open", !expanded);
  });
}

function initializeScene() {
  const host = document.querySelector("#pachuco-scene");
  if (!host) return;

  try {
    const scene = new THREE.Scene();
    scene.background = null;
    const camera = new THREE.PerspectiveCamera(42, host.clientWidth / host.clientHeight, 0.1, 100);
    camera.position.set(0, 2.2, 5.2);
    const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 1.7));
    renderer.setSize(host.clientWidth, host.clientHeight);
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    host.replaceChildren(renderer.domElement);

    scene.add(new THREE.AmbientLight(0xffffff, 1.1));
    const keyLight = new THREE.DirectionalLight(0xffedcd, 2.4);
    keyLight.position.set(4, 6, 4);
    keyLight.castShadow = true;
    scene.add(keyLight);
    const tealLight = new THREE.PointLight(0x2d5f5f, 35, 18);
    tealLight.position.set(-4, 2, 2);
    scene.add(tealLight);
    const goldLight = new THREE.PointLight(0xf4b942, 25, 16);
    goldLight.position.set(4, 3, 1);
    scene.add(goldLight);

    const controls = new OrbitControls(camera, renderer.domElement);
    controls.target.set(0, 1.6, 0);
    controls.enablePan = false;
    controls.minDistance = 3;
    controls.maxDistance = 9;
    controls.minPolarAngle = 0.5;
    controls.maxPolarAngle = Math.PI / 2.05;
    controls.update();

    const group = new THREE.Group();
    scene.add(group);
    const loader = new GLTFLoader();
    loader.load(
      appUrl("/models/pachuco.glb"),
      (gltf) => {
        const model = gltf.scene;
        const bounds = new THREE.Box3().setFromObject(model);
        const size = bounds.getSize(new THREE.Vector3());
        const center = bounds.getCenter(new THREE.Vector3());
        const scale = 3 / Math.max(size.y, 0.001);
        model.scale.setScalar(scale);
        model.position.set(-center.x * scale, -bounds.min.y * scale, -center.z * scale);
        model.traverse((node) => {
          if (node.isMesh) {
            node.castShadow = true;
            node.receiveShadow = true;
          }
        });
        group.add(model);
        const loading = host.querySelector(".scene-loading");
        loading?.remove();
      },
      (event) => {
        const loading = host.querySelector(".scene-loading span:last-child");
        if (!loading) return;
        loading.textContent = event.lengthComputable && event.total > 0
          ? `Descargando personaje 3D… ${Math.round((event.loaded / event.total) * 100)}%`
          : "Descargando el personaje 3D (el archivo es grande)…";
      },
      (error) => {
        console.error("No se pudo cargar el personaje 3D.", error);
        const loading = host.querySelector(".scene-loading");
        if (loading) {
          loading.textContent = "No se encontró el personaje 3D. Copia public/models/pachuco.glb en la carpeta models junto a index.php y recarga la página.";
        }
      },
    );

    const resize = new ResizeObserver(() => {
      const width = host.clientWidth;
      const height = host.clientHeight;
      if (!width || !height) return;
      camera.aspect = width / height;
      camera.updateProjectionMatrix();
      renderer.setSize(width, height);
    });
    resize.observe(host);
    const clock = new THREE.Clock();
    const animate = () => {
      requestAnimationFrame(animate);
      const time = clock.getElapsedTime();
      const talking = document.body.classList.contains("pachuco-speaking");
      group.position.y = Math.abs(Math.sin(time * 2)) * 0.04 + (talking ? Math.abs(Math.sin(time * 8)) * 0.035 : 0);
      group.rotation.x = talking ? Math.sin(time * 8) * 0.025 : 0;
      controls.update();
      renderer.render(scene, camera);
    };
    animate();
  } catch (error) {
    console.error("No se pudo iniciar la escena 3D.", error);
    const message = document.querySelector("#scene-error");
    if (message) {
      message.textContent = "Este navegador no pudo iniciar la escena 3D.";
      message.hidden = false;
    }
  }
}

function initializeChat() {
  const form = document.querySelector("#chat-form");
  if (!form) return;

  const input = document.querySelector("#chat-input");
  const messagesElement = document.querySelector("#chat-messages");
  const errorElement = document.querySelector("#chat-error");
  const voiceErrorElement = document.querySelector("#voice-error");
  const submit = document.querySelector("#chat-submit");
  const topics = document.querySelector("#chat-topics");
  const mic = document.querySelector("#mic-button");
  const voiceToggle = document.querySelector("#voice-toggle");
  const history = [];
  let busy = false;
  let voiceEnabled = true;
  let currentAudio = null;
  let currentAudioUrl = null;
  let currentUtterance = null;
  let resolveActivePlayback = null;
  let speechRecognition = null;

  const addMessage = (role, text, extraClass = "") => {
    const message = document.createElement("p");
    message.className = `message ${role}${extraClass ? ` ${extraClass}` : ""}`;
    message.textContent = text;
    messagesElement.append(message);
    messagesElement.scrollTop = messagesElement.scrollHeight;
    return message;
  };
  const showError = (element, text) => {
    element.textContent = text;
    element.hidden = false;
  };
  const stopAudio = () => {
    if (currentAudio) {
      currentAudio.pause();
      currentAudio = null;
    }
    if (currentAudioUrl) {
      URL.revokeObjectURL(currentAudioUrl);
      currentAudioUrl = null;
    }
    window.speechSynthesis?.cancel();
    currentUtterance = null;
    resolveActivePlayback?.();
    resolveActivePlayback = null;
    document.body.classList.remove("pachuco-speaking");
  };

  function speakWithBrowser(text) {
    if (!window.speechSynthesis || !window.SpeechSynthesisUtterance) {
      return Promise.reject(new Error("Este navegador no tiene voz de respaldo."));
    }
    const utterance = new SpeechSynthesisUtterance(text);
    utterance.lang = "es-MX";
    currentUtterance = utterance;
    return new Promise((resolve, reject) => {
      let settled = false;
      const clean = () => {
        if (currentUtterance === utterance) currentUtterance = null;
        document.body.classList.remove("pachuco-speaking");
      };
      const finish = () => {
        if (settled) return;
        settled = true;
        clean();
        if (resolveActivePlayback === finish) resolveActivePlayback = null;
        resolve();
      };
      const fail = () => {
        if (settled) return;
        settled = true;
        clean();
        if (resolveActivePlayback === finish) resolveActivePlayback = null;
        reject(new Error("No se pudo reproducir la voz del navegador."));
      };
      resolveActivePlayback = finish;
      utterance.onstart = () => document.body.classList.add("pachuco-speaking");
      utterance.onend = finish;
      utterance.onerror = fail;
      window.speechSynthesis.speak(utterance);
    });
  }

  async function speak(text) {
    if (!voiceEnabled) return;
    voiceErrorElement.hidden = true;
    const phrases = text.match(/[^.!?\n]+[.!?]*/g)?.map((part) => part.trim()).filter(Boolean) || [text];
    const chunks = phrases.length <= 2 ? phrases : [phrases[0], phrases[1], phrases.slice(2).join(" ")];
    let useBrowserFallback = false;
    for (const phrase of chunks) {
      if (!voiceEnabled) return;
      if (useBrowserFallback) {
        try {
          await speakWithBrowser(phrase);
        } catch (error) {
          showError(voiceErrorElement, error instanceof Error ? error.message : "Falló la voz de respaldo del navegador.");
          return;
        }
        continue;
      }
      try {
        const response = await fetch(appUrl("/api/voice"), {
          method: "POST",
          headers: { "Content-Type": "application/json", "X-CSRF-Token": csrfToken() },
          body: JSON.stringify({ texto: phrase }),
        });
        if (!response.ok) {
          const data = await response.json().catch(() => ({}));
          throw new Error(data.error || `OpenAI respondió con HTTP ${response.status}.`);
        }
        const audioUrl = URL.createObjectURL(await response.blob());
        const audio = new Audio(audioUrl);
        currentAudio = audio;
        currentAudioUrl = audioUrl;
        await new Promise((resolve, reject) => {
          let settled = false;
          const clean = () => {
            if (currentAudio === audio) currentAudio = null;
            if (currentAudioUrl === audioUrl) currentAudioUrl = null;
            URL.revokeObjectURL(audioUrl);
            document.body.classList.remove("pachuco-speaking");
          };
          const finish = () => {
            if (settled) return;
            settled = true;
            clean();
            if (resolveActivePlayback === finish) resolveActivePlayback = null;
            resolve();
          };
          const fail = (error) => {
            if (settled) return;
            settled = true;
            clean();
            if (resolveActivePlayback === finish) resolveActivePlayback = null;
            reject(error);
          };
          resolveActivePlayback = finish;
          audio.addEventListener("play", () => document.body.classList.add("pachuco-speaking"), { once: true });
          audio.addEventListener("ended", finish, { once: true });
          audio.addEventListener("pause", finish, { once: true });
          audio.addEventListener("error", () => fail(new Error("No se pudo reproducir el audio de OpenAI.")), { once: true });
          audio.play().catch(fail);
        });
      } catch (error) {
        useBrowserFallback = true;
        try {
          await speakWithBrowser(phrase);
        } catch (fallbackError) {
          const reason = fallbackError instanceof Error ? ` ${fallbackError.message}` : "";
          showError(voiceErrorElement, `Falló OpenAI TTS y no se pudo usar la voz de respaldo.${reason}`);
          return;
        }
      }
    }
  }

  async function ask(question) {
    const clean = question.trim();
    if (!clean || busy) return;
    busy = true;
    addMessage("user", clean);
    input.value = "";
    errorElement.hidden = true;
    voiceErrorElement.hidden = true;
    topics.replaceChildren();
    submit.disabled = true;
    const pending = addMessage("assistant", "El Bato está pensando…", "pending");
    try {
      const response = await postJson(appUrl("/api/chat"), { mensaje: clean, historial: history.slice(-10) });
      pending.remove();
      history.push({ rol: "usuario", texto: clean }, { rol: "cronista", texto: response.respuesta });
      addMessage("assistant", response.respuesta);
      for (const topic of response.temasRelacionados || []) {
        const button = document.createElement("button");
        button.type = "button";
        button.className = "topic-button";
        button.textContent = topic.etiqueta;
        button.addEventListener("click", () => void ask(topic.etiqueta));
        topics.append(button);
      }
      void speak(response.respuesta);
    } catch (error) {
      pending.remove();
      showError(errorElement, error instanceof Error ? error.message : "No se pudo conectar con OpenAI.");
      for (const label of ["¿Quiénes eran los pachucos?", "El traje zoot"]) {
        const button = document.createElement("button");
        button.type = "button";
        button.className = "topic-button";
        button.textContent = label;
        button.addEventListener("click", () => void ask(label));
        topics.append(button);
      }
    } finally {
      busy = false;
      submit.disabled = input.value.trim() === "";
      input.focus();
    }
  }

  form.addEventListener("submit", (event) => {
    event.preventDefault();
    void ask(input.value);
  });
  input.addEventListener("input", () => {
    submit.disabled = busy || input.value.trim() === "";
  });
  topics.addEventListener("click", (event) => {
    const button = event.target.closest("[data-topic]");
    if (button) void ask(button.dataset.topic);
  });
  voiceToggle.addEventListener("click", () => {
    voiceEnabled = !voiceEnabled;
    voiceToggle.classList.toggle("active", voiceEnabled);
    voiceToggle.textContent = voiceEnabled ? "🔊" : "🔇";
    voiceToggle.setAttribute("aria-label", voiceEnabled ? "Silenciar voz" : "Activar voz");
    if (!voiceEnabled) stopAudio();
  });
  mic.addEventListener("click", () => {
    const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (!Recognition) {
      showError(errorElement, "Tu navegador no soporta el micrófono. Prueba Chrome o Edge.");
      return;
    }
    if (speechRecognition) {
      speechRecognition.stop();
      return;
    }
    stopAudio();
    const recognition = new Recognition();
    speechRecognition = recognition;
    recognition.lang = "es-MX";
    recognition.interimResults = true;
    recognition.maxAlternatives = 1;
    mic.classList.add("active");
    errorElement.hidden = true;
    recognition.onresult = (event) => {
      let finalText = "";
      let partialText = "";
      for (let index = 0; index < event.results.length; index++) {
        const result = event.results[index];
        if (result.isFinal) finalText += result[0].transcript;
        else partialText += result[0].transcript;
      }
      input.value = (finalText + partialText).trim();
      submit.disabled = busy || input.value.trim() === "";
    };
    recognition.onerror = (event) => {
      const errors = {
        "not-allowed": "Permite el micrófono en la barra de direcciones e inténtalo otra vez.",
        "no-speech": "No te escuché, carnal. Intenta de nuevo.",
        network: "Falló la conexión del reconocimiento de voz. Revisa internet.",
      };
      showError(errorElement, errors[event.error] || "No se pudo usar el micrófono.");
    };
    recognition.onend = () => {
      speechRecognition = null;
      mic.classList.remove("active");
      if (input.value.trim()) void ask(input.value);
    };
    recognition.start();
  });
}

function initializeGlossary() {
  const grid = document.querySelector("#glossary-grid");
  if (!grid) return;
  const search = document.querySelector("#glossary-search");
  let category = "Todas";
  const filter = () => {
    const query = search.value.toLocaleLowerCase("es");
    for (const card of grid.querySelectorAll(".glossary-card")) {
      card.hidden = (category !== "Todas" && card.dataset.category !== category)
        || !card.dataset.search.includes(query);
    }
  };
  search.addEventListener("input", filter);
  document.querySelector("#category-filters").addEventListener("click", (event) => {
    const button = event.target.closest("[data-category]");
    if (!button) return;
    category = button.dataset.category;
    document.querySelectorAll(".filter-button").forEach((item) => item.classList.toggle("selected", item === button));
    filter();
  });
}

async function initializeAuth() {
  const form = document.querySelector("[data-auth-form]");
  const message = document.querySelector("#auth-message");
  let email = document.querySelector("#auth-email")?.value ?? "";

  const setMessage = (text, isError = false) => {
    if (!message) return;
    message.textContent = text;
    message.classList.toggle("error", isError);
    message.hidden = !text;
  };
  const authAction = async (action, data = {}) => {
    const result = await postJson(`${appUrl("/api/auth")}?action=${encodeURIComponent(action)}`, data);
    return result;
  };

  const route = location.pathname.slice(appBasePath.length) || "/";
  if (route === "/reset-password" && location.hash.includes("access_token=")) {
    const fragment = new URLSearchParams(location.hash.slice(1));
    const accessToken = fragment.get("access_token");
    const refreshToken = fragment.get("refresh_token");
    if (accessToken) {
      try {
        await authAction("restore-session", { accessToken, refreshToken });
        history.replaceState(null, "", appUrl("/reset-password"));
        setMessage("Escribe tu contraseña nueva para terminar la recuperación.");
      } catch (error) {
        setMessage(error instanceof Error ? error.message : "El enlace de recuperación no es válido.", true);
      }
    }
  }

  form?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    setMessage("");
    const formData = new FormData(form);
    email = String(formData.get("email") || email).trim();
    const data = Object.fromEntries(formData.entries());
    try {
      const result = await authAction(form.dataset.authForm, {
        ...data,
        email,
        redirectTo: location.search ? new URLSearchParams(location.search).get("next") : appUrl("/"),
      });
      if (form.dataset.authForm === "sign-up" && result.needsVerification) {
        form.classList.add("hidden");
        document.querySelector("#verify-panel")?.classList.remove("hidden");
        document.querySelector("#auth-title").textContent = "Revisa tu correo";
        document.querySelector("#auth-description").textContent = `Escribe el código que enviamos a ${email}.`;
        setMessage("También puedes abrir el enlace que llegó en el correo.");
      } else if (form.dataset.authForm === "forgot-password") {
        setMessage(result.message);
        button.disabled = false;
      } else if (form.dataset.authForm === "update-password") {
        setMessage("Contraseña actualizada. Ya puedes iniciar sesión.");
        form.reset();
        button.disabled = false;
      } else if (result.redirectTo) {
        location.assign(result.redirectTo);
      } else if (form.dataset.authForm === "sign-in") {
        location.assign(appUrl("/"));
      }
    } catch (error) {
      setMessage(error instanceof Error ? error.message : "No se pudo completar la operación.", true);
      button.disabled = false;
    }
  });

  document.querySelector('[data-auth-action="verify-email"]')?.addEventListener("click", async (event) => {
    const button = event.currentTarget;
    button.disabled = true;
    try {
      const result = await authAction("verify-email", { email, code: document.querySelector("#verify-code").value.trim() });
      location.assign(result.redirectTo || appUrl("/"));
    } catch (error) {
      setMessage(error instanceof Error ? error.message : "No se pudo verificar el código.", true);
      button.disabled = false;
    }
  });
  document.querySelector('[data-auth-action="resend-email"]')?.addEventListener("click", async (event) => {
    const button = event.currentTarget;
    button.disabled = true;
    try {
      const result = await authAction("resend-email", { email });
      setMessage(result.message);
    } catch (error) {
      setMessage(error instanceof Error ? error.message : "No se pudo reenviar el correo.", true);
    } finally {
      button.disabled = false;
    }
  });
  document.querySelectorAll("[data-sign-out]").forEach((button) => {
    button.addEventListener("click", async () => {
      try {
        await authAction("sign-out");
        location.assign(appUrl("/"));
      } catch (error) {
        setMessage(error instanceof Error ? error.message : "No se pudo cerrar sesión.", true);
      }
    });
  });
}

initializeMenu();
initializeScene();
initializeChat();
initializeGlossary();
void initializeAuth();

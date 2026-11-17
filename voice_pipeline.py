"""Pipeline de voz 100% local e gratuito para o Stars Polaris.

- STT: faster-whisper (CPU / int8, idioma 'pt')
- TTS: piper-tts (voz natural pt_BR-faber-medium)
- Isolamento: pesos e dependências armazenados dentro de `.venv/models/`
"""

from __future__ import annotations

import argparse
import io
import os
import shutil
import time
import wave
from pathlib import Path
from typing import Iterator

from faster_whisper import WhisperModel
from huggingface_hub import hf_hub_download
from piper import PiperVoice

BASE_DIR = Path(__file__).resolve().parent
VENV_MODELS_DIR = BASE_DIR / ".venv" / "models"
WHISPER_DIR = VENV_MODELS_DIR / "whisper"
PIPER_DIR = VENV_MODELS_DIR / "piper"
DEFAULT_OUT_DIR = BASE_DIR / "voice_out"

PIPER_REPO_ID = "rhasspy/piper-voices"
PIPER_VOICE_SUBDIR = "pt/pt_BR/faber/medium"
PIPER_VOICE_NAME = "pt_BR-faber-medium"

MAX_AUDIO_BYTES = 25 * 1024 * 1024
MAX_TTS_CHARS = 4000


def ensure_piper_model(
    models_dir: Path = PIPER_DIR,
    voice_name: str = PIPER_VOICE_NAME,
    voice_subdir: str = PIPER_VOICE_SUBDIR,
) -> Path:
    """Garante o download do modelo Piper pt_BR dentro de `.venv/models/piper`."""
    models_dir.mkdir(parents=True, exist_ok=True)
    onnx_path = models_dir / f"{voice_name}.onnx"
    json_path = models_dir / f"{voice_name}.onnx.json"
    cache_dir = models_dir / "_hf_cache"

    for filename, target in (
        (f"{voice_name}.onnx", onnx_path),
        (f"{voice_name}.onnx.json", json_path),
    ):
        if not target.exists():
            downloaded = hf_hub_download(
                repo_id=PIPER_REPO_ID,
                filename=f"{voice_subdir}/{filename}",
                local_dir=str(cache_dir),
            )
            shutil.move(str(downloaded), str(target))

    return onnx_path


class LocalVoicePipeline:
    """Pipeline local de Speech-to-Text (faster-whisper) e Text-to-Speech (piper-tts)."""

    def __init__(
        self,
        whisper_model: str = "small",
        language: str = "pt",
        whisper_dir: Path = WHISPER_DIR,
        piper_dir: Path = PIPER_DIR,
    ) -> None:
        self.language = language
        whisper_dir.mkdir(parents=True, exist_ok=True)

        # Isola também o cache do HuggingFace dentro do `.venv`
        os.environ.setdefault("HF_HOME", str(VENV_MODELS_DIR / "hf_home"))
        os.environ.setdefault("HF_HUB_DISABLE_SYMLINKS_WARNING", "1")

        self.stt = WhisperModel(
            whisper_model,
            device="cpu",
            compute_type="int8",
            download_root=str(whisper_dir),
        )
        onnx_path = ensure_piper_model(models_dir=piper_dir)
        self.tts = PiperVoice.load(str(onnx_path))

    def transcribe(self, audio_path: str | Path) -> str:
        """Transcreve um arquivo de áudio para texto em português."""
        path = Path(audio_path)
        if not path.is_file():
            raise FileNotFoundError(f"Arquivo de áudio não encontrado: {path}")
        size = path.stat().st_size
        if size <= 0:
            raise ValueError("Arquivo de áudio vazio.")
        if size > MAX_AUDIO_BYTES:
            raise ValueError(f"Arquivo de áudio excede o limite de {MAX_AUDIO_BYTES} bytes.")

        segments, _info = self.stt.transcribe(
            str(path),
            language=self.language,
            beam_size=1,
            vad_filter=True,
        )
        return " ".join(seg.text.strip() for seg in segments if seg.text.strip()).strip()

    @staticmethod
    def _validate_tts_text(text: str) -> str:
        clean = (text or "").strip()
        if not clean:
            raise ValueError("Texto para síntese de voz está vazio.")
        if len(clean) > MAX_TTS_CHARS:
            raise ValueError(f"Texto excede o limite de {MAX_TTS_CHARS} caracteres.")
        return clean

    def synthesize_wav(self, text: str, output_path: str | Path) -> Path:
        """Sintetiza texto em fala e grava um arquivo `.wav`."""
        clean = self._validate_tts_text(text)
        out = Path(output_path)
        out.parent.mkdir(parents=True, exist_ok=True)
        with wave.open(str(out), "wb") as wav_file:
            self.tts.synthesize_wav(clean, wav_file)
        return out

    def synthesize_stream(self, text: str) -> Iterator[bytes]:
        """Gera chunks de áudio PCM int16 em streaming para reprodução ou resposta HTTP."""
        clean = self._validate_tts_text(text)
        for chunk in self.tts.synthesize(clean):
            yield chunk.audio_int16_bytes

    def synthesize_wav_bytes(self, text: str) -> bytes:
        """Retorna um `.wav` completo em memória (útil para APIs/serviços)."""
        clean = self._validate_tts_text(text)
        buf = io.BytesIO()
        with wave.open(buf, "wb") as wav_file:
            self.tts.synthesize_wav(clean, wav_file)
        return buf.getvalue()

    def process_audio(
        self,
        input_audio: str | Path,
        output_wav: str | Path,
        reply_prefix: str = "Você disse: ",
    ) -> tuple[str, Path]:
        """Recebe um áudio de entrada, transcreve e sintetiza a resposta em `.wav`."""
        transcript = self.transcribe(input_audio)
        reply_text = (
            f"{reply_prefix}{transcript}"
            if transcript
            else "Não foi possível identificar fala no áudio enviado."
        )
        out_path = self.synthesize_wav(reply_text, output_wav)
        return transcript, out_path


def run_self_test(pipeline: LocalVoicePipeline) -> int:
    """Teste ponta a ponta sem microfone: gera áudio pt-BR, transcreve e responde em `.wav`."""
    DEFAULT_OUT_DIR.mkdir(parents=True, exist_ok=True)
    input_wav = DEFAULT_OUT_DIR / "teste_entrada.wav"
    reply_wav = DEFAULT_OUT_DIR / "teste_resposta.wav"

    sample_text = "Olá, o pipeline de voz local do Stars Polaris está funcionando perfeitamente."
    t0 = time.perf_counter()
    pipeline.synthesize_wav(sample_text, input_wav)
    t_tts_in = time.perf_counter() - t0

    t1 = time.perf_counter()
    transcript, out_path = pipeline.process_audio(input_wav, reply_wav)
    t_roundtrip = time.perf_counter() - t1

    print(f"[TTS entrada] {input_wav} ({input_wav.stat().st_size} bytes) em {t_tts_in:.2f}s")
    print(f"[STT transcrição] {transcript!r}")
    print(f"[TTS resposta] {out_path} ({out_path.stat().st_size} bytes) em {t_roundtrip:.2f}s")
    return 0 if transcript else 1


def main() -> int:
    parser = argparse.ArgumentParser(description="Pipeline de voz 100% local (faster-whisper + piper-tts)")
    parser.add_argument("--whisper-model", default="small", choices=("small", "medium"), help="Modelo faster-whisper")
    parser.add_argument("--input", type=Path, help="Arquivo de áudio de entrada (.wav, .mp3, .ogg, etc.)")
    parser.add_argument("--output", type=Path, default=DEFAULT_OUT_DIR / "resposta.wav", help="Arquivo .wav de saída")
    parser.add_argument("--tts-only", type=str, help="Texto para sintetizar diretamente em --output")
    parser.add_argument("--self-test", action="store_true", help="Executa teste ponta a ponta (TTS -> STT -> TTS)")
    args = parser.parse_args()

    pipeline = LocalVoicePipeline(whisper_model=args.whisper_model, language="pt")

    if args.self_test:
        return run_self_test(pipeline)

    if args.tts_only:
        out = pipeline.synthesize_wav(args.tts_only, args.output)
        print(f"Áudio sintetizado em: {out}")
        return 0

    if args.input:
        transcript, out = pipeline.process_audio(args.input, args.output)
        print(f"Transcrição: {transcript}")
        print(f"Resposta em áudio: {out}")
        return 0

    parser.print_help()
    return 0


if __name__ == "__main__":
    raise SystemExit(main())

from functools import lru_cache

from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    """Konfigurasi dari variabel lingkungan berprefiks AI_ (atau file .env)."""

    model_config = SettingsConfigDict(env_prefix="AI_", env_file=".env", extra="ignore")

    llm_base_url: str = "http://127.0.0.1:11434/v1"
    llm_api_key: str = "ollama"
    llm_model: str = "qwen2.5:3b"
    llm_timeout: float = 180.0
    llm_temperature: float = 0.1

    jagapadi_api_url: str = "http://127.0.0.1:8000/api"
    jagapadi_timeout: float = 30.0

    shared_secret: str = ""

    # json: pemilihan tool via JSON mode (andal untuk model kecil/lokal); native: tool calling OpenAI.
    tool_mode: str = "json"
    max_tool_rounds: int = 3
    tool_result_max_chars: int = 3500


@lru_cache
def get_settings() -> Settings:
    return Settings()

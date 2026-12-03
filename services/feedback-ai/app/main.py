import os

from fastapi import FastAPI, HTTPException, Request
from fastapi.exceptions import RequestValidationError
from fastapi.responses import JSONResponse

from .providers import OllamaProvider, configured_provider
from .rules import RULES, guards
from .schema import Analysis, ClassificationInput, WritingInput, WritingOutput

app = FastAPI(title="Yaandu internal feedback classifier", docs_url=None, redoc_url=None, openapi_url=None)
provider = configured_provider()


@app.middleware("http")
async def rule_version(request: Request, call_next):
    if request.url.path in {"/v1/classify", "/v1/write"}:
        requested = request.headers.get("X-Yaandu-Rule-Version")
        if requested is not None and requested != RULES["version"]:
            return JSONResponse(status_code=409, content={"error": "rule_version_mismatch"})
    response = await call_next(request)
    response.headers["X-Yaandu-Rule-Version"] = RULES["version"]
    return response


@app.exception_handler(RequestValidationError)
async def invalid_payload(_request: Request, _error: RequestValidationError) -> JSONResponse:
    return JSONResponse(status_code=422, content={"error": "invalid_classification_request"})


@app.get("/health")
def health() -> dict[str, str]:
    return {"status": "ok"}


@app.post("/v1/classify", response_model=Analysis)
def analyze(body: ClassificationInput) -> Analysis:
    return provider.analyze(body)


@app.post("/v1/write", response_model=WritingOutput)
def writing(body: WritingInput) -> WritingOutput:
    if os.getenv("AI_LOCAL_WRITING_ENABLED", "false").lower() != "true" or not isinstance(provider, OllamaProvider):
        raise HTTPException(503, "Local model writing is unavailable.")
    source = ClassificationInput(
        text=body.text, language_hint=body.locale, targets=[],
        sensitive_redacted=any(marker in body.text for marker in ("[EMAIL]", "[PHONE]", "[IDENTIFIER]")),
    )
    if guards(source):
        raise HTTPException(422, "This input requires manual handling.")
    result = provider.write(body)
    if result is None:
        raise HTTPException(503, "Local model writing is unavailable.")
    return result

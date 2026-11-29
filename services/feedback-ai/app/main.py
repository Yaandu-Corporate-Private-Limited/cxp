from fastapi import FastAPI, Request
from fastapi.exceptions import RequestValidationError
from fastapi.responses import JSONResponse

from .providers import configured_provider
from .schema import Analysis, ClassificationInput

app = FastAPI(title="Yaandu internal feedback classifier", docs_url=None, redoc_url=None, openapi_url=None)
provider = configured_provider()


@app.exception_handler(RequestValidationError)
async def invalid_payload(_request: Request, _error: RequestValidationError) -> JSONResponse:
    return JSONResponse(status_code=422, content={"error": "invalid_classification_request"})


@app.get("/health")
def health() -> dict[str, str]:
    return {"status": "ok"}


@app.post("/v1/classify", response_model=Analysis)
def analyze(body: ClassificationInput) -> Analysis:
    return provider.analyze(body)

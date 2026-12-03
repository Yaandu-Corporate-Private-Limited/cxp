FROM python:3.13-slim
ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1
WORKDIR /yaandu/services/feedback-ai
COPY services/feedback-ai/requirements.txt .
RUN pip install --no-cache-dir --require-hashes -r requirements.txt
COPY resources/ai/rules.json /yaandu/resources/ai/rules.json
COPY services/feedback-ai/app ./app
USER 10001:10001
CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8000", "--no-access-log", "--no-proxy-headers"]

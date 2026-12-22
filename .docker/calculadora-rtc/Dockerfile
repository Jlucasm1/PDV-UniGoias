# ================================================================
# Calculadora oficial de CBS/IBS/IS (Reforma Tributária do Consumo)
# Fonte: https://github.com/ReceitaFederal/calculadora-rtc-regime-regular (MIT)
#
# Fixada em um commit revisado. Para atualizar as tabelas/regras da
# Receita, altere RTC_COMMIT, rode os testes do PDV e só então publique.
# ================================================================
ARG RTC_COMMIT=0d4b073da96db8d015e50736d1552bbc7623224e

# O repositório não versiona o maven-wrapper.jar; usa-se o Maven da imagem oficial.
FROM maven:3.9-eclipse-temurin-25 AS build
ARG RTC_COMMIT
RUN apt-get update && apt-get install -y --no-install-recommends git ca-certificates \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /src
RUN git init -q . \
    && git remote add origin https://github.com/ReceitaFederal/calculadora-rtc-regime-regular.git \
    && git fetch -q --depth 1 origin "${RTC_COMMIT}" \
    && git checkout -q FETCH_HEAD
RUN mkdir -p ./calculadora/db \
    && mvn --batch-mode -q flyway:migrate -Dflyway.configFiles=./flyway/flyway-pro.conf --errors \
    && mvn --batch-mode -q clean package -DskipTests

FROM eclipse-temurin:25-jre
RUN apt-get update && apt-get install -y --no-install-recommends curl \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /app
COPY --from=build /src/target/api-regime-geral.jar /app/api-regime-geral.jar
COPY --from=build /src/calculadora/db /app/calculadora/db
ENV SERVER_PORT=8080
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=5 \
    CMD curl -sf http://localhost:8080/api/calculadora/dados-abertos/ufs > /dev/null || exit 1
ENTRYPOINT ["java", "-Dspring.profiles.active=offline", "-jar", "/app/api-regime-geral.jar"]

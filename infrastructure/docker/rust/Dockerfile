FROM rust:1.86-alpine AS builder
ARG BIN_NAME
RUN apk add --no-cache musl-dev
WORKDIR /workspace
COPY Cargo.toml ./
COPY services ./services
RUN cargo build --release --bin "${BIN_NAME}"

FROM alpine:3.21
ARG BIN_NAME
COPY --from=builder /workspace/target/release/${BIN_NAME} /usr/local/bin/service
CMD ["/usr/local/bin/service"]

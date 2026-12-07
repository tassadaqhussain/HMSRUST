use axum::{Json, Router, routing::get};
use chrono::Utc;
use serde::Serialize;
use std::net::SocketAddr;
use tower_http::trace::TraceLayer;

#[derive(Serialize)]
struct HealthResponse {
    service: &'static str,
    status: &'static str,
    boundary: &'static str,
    timestamp: String,
}

async fn health() -> Json<HealthResponse> {
    Json(HealthResponse {
        service: "rust-device-gateway",
        status: "healthy",
        boundary: "ingests device protocols and publishes v1 events; never writes Laravel clinical tables directly",
        timestamp: Utc::now().to_rfc3339(),
    })
}

async fn ready() -> Json<HealthResponse> {
    health().await
}

#[tokio::main]
async fn main() {
    tracing_subscriber::fmt().with_env_filter("info").json().init();

    let port: u16 = std::env::var("PORT")
        .ok()
        .and_then(|v| v.parse().ok())
        .unwrap_or(9101);

    let app = Router::new()
        .route("/health", get(health))
        .route("/ready", get(ready))
        .layer(TraceLayer::new_for_http());

    let addr = SocketAddr::from(([0, 0, 0, 0], port));
    tracing::info!(%addr, "starting rust-device-gateway");
    let listener = tokio::net::TcpListener::bind(addr).await.expect("bind port");
    axum::serve(listener, app).await.expect("serve axum");
}

use axum::{Json, Router, routing::get};
use chrono::Utc;
use serde::Serialize;
use std::net::SocketAddr;
use tower_http::trace::TraceLayer;

#[derive(Serialize)]
struct HealthResponse {
    service: &'static str,
    status: &'static str,
    timestamp: String,
}

async fn health() -> Json<HealthResponse> {
    Json(HealthResponse {
        service: "rust-fhir-engine",
        status: "healthy",
        timestamp: Utc::now().to_rfc3339(),
    })
}

#[tokio::main]
async fn main() {
    tracing_subscriber::fmt().with_env_filter("info").json().init();
    let port: u16 = std::env::var("PORT").ok().and_then(|v| v.parse().ok()).unwrap_or(9102);
    let app = Router::new()
        .route("/health", get(health))
        .route("/ready", get(health))
        .layer(TraceLayer::new_for_http());
    let addr = SocketAddr::from(([0, 0, 0, 0], port));
    tracing::info!(%addr, "starting rust-fhir-engine");
    let listener = tokio::net::TcpListener::bind(addr).await.expect("bind port");
    axum::serve(listener, app).await.expect("serve axum");
}

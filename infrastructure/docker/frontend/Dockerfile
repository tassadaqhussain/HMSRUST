FROM node:22-alpine AS builder
ARG APP_FILTER
ARG APP_DIR

RUN corepack enable && corepack prepare pnpm@11.16.0 --activate
WORKDIR /workspace

COPY pnpm-workspace.yaml package.json ./
COPY packages ./packages
COPY ${APP_DIR} ./${APP_DIR}

RUN pnpm install --filter "${APP_FILTER}..." --frozen-lockfile || pnpm install --filter "${APP_FILTER}..."
RUN pnpm --filter "${APP_FILTER}" build

FROM nginx:1.27-alpine
ARG APP_DIR
COPY --from=builder /workspace/${APP_DIR}/dist /usr/share/nginx/html
EXPOSE 80
CMD ["nginx", "-g", "daemon off;"]

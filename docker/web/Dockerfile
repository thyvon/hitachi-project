FROM node:22-alpine

RUN corepack enable

WORKDIR /app

COPY package.json pnpm-workspace.yaml pnpm-lock.yaml ./
COPY apps/web/package.json apps/web/
COPY packages/ packages/
# --ignore-scripts mirrors the CI install: the native postinstalls pnpm 11
# would block (esbuild, @swc/core, @parcel/watcher) are not needed by
# `next build`, which CI proves by building the same way.
RUN pnpm install --frozen-lockfile --ignore-scripts

COPY apps/web apps/web

# Inlined into the browser bundle at build time. Presence is enforced by
# docker-compose.prod.yml (${NEXT_PUBLIC_API_URL:?...}) — the Dockerfile ENV
# form cannot carry an error message with spaces in it.
ARG NEXT_PUBLIC_API_URL
ENV NEXT_PUBLIC_API_URL=${NEXT_PUBLIC_API_URL}

RUN pnpm --filter web build

EXPOSE 3000
CMD ["pnpm", "--filter", "web", "start"]

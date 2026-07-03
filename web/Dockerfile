# ── SasaSend web (Next.js) — production image for Railway ──────────────────
# Built from the REPO ROOT context (Railway monorepo), so all paths are web/*.
# The web service sets RAILWAY_DOCKERFILE_PATH=web/Dockerfile to select this.

# 1. Install dependencies.
FROM node:22-alpine AS deps
WORKDIR /app
COPY web/package.json web/package-lock.json ./
RUN npm ci

# 2. Build. NEXT_PUBLIC_* are baked at build time, so they must be present now;
#    Railway passes service variables into the build as these build args.
FROM node:22-alpine AS builder
WORKDIR /app
ARG NEXT_PUBLIC_API_URL
ARG NEXT_PUBLIC_PLATFORM_DOMAIN
ENV NEXT_PUBLIC_API_URL=$NEXT_PUBLIC_API_URL
ENV NEXT_PUBLIC_PLATFORM_DOMAIN=$NEXT_PUBLIC_PLATFORM_DOMAIN
ENV NEXT_TELEMETRY_DISABLED=1
COPY --from=deps /app/node_modules ./node_modules
COPY web/ ./
RUN npm run build

# 3. Minimal runtime: Next.js standalone output + static assets.
FROM node:22-alpine AS runner
WORKDIR /app
ENV NODE_ENV=production
ENV NEXT_TELEMETRY_DISABLED=1
# Standalone server binds this; 0.0.0.0 so Railway can reach it.
ENV HOSTNAME=0.0.0.0
ENV PORT=3000

# Run as an unprivileged user.
RUN addgroup -g 1001 -S nodejs && adduser -S nextjs -u 1001

COPY --from=builder /app/public ./public
COPY --from=builder --chown=nextjs:nodejs /app/.next/standalone ./
COPY --from=builder --chown=nextjs:nodejs /app/.next/static ./.next/static

USER nextjs
EXPOSE 3000

CMD ["node", "server.js"]

FROM node:22-alpine
WORKDIR /app
ENV NODE_ENV=production
COPY package.json package-lock.json ./
RUN npm ci --omit=dev && npm cache clean --force
COPY server.mjs ./
RUN mkdir -p /data/sessions && chown -R node:node /data /app
USER node
EXPOSE 3001
CMD ["node", "server.mjs"]

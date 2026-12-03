FROM node:22-alpine

RUN mkdir -p /app/node_modules && chown -R node:node /app
WORKDIR /app
USER node

COPY --chown=node:node package*.json ./
RUN npm ci

EXPOSE 5173
CMD ["npm", "run", "dev", "--", "--host", "0.0.0.0"]

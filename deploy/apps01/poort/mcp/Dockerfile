# MCP server for the server tasks (ADR 0197): Node plus the ssh client, one file, no packages from npm. Built on apps01 by installeren.sh.
FROM mirror.gcr.io/library/node:24-alpine@sha256:0b019592717d952c939500c73f855a8441f7b6d0b9ad4b4cdcaf086c7de477c4
RUN apk add --no-cache openssh-client-default && rm -rf /usr/local/lib/node_modules /opt/yarn*
WORKDIR /app
COPY --chmod=644 server.mjs ./
USER node
EXPOSE 8080
CMD ["node", "/app/server.mjs"]

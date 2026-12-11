# Project Transfer: Public (Slave) -> Intranet (Master)

Slave (public) accepts project submissions; Master (intranet) periodically pulls
the queued projects, downloads their files, and confirms back so the slave can
mark them transferred.

Key code:
- `src/App/UserdirectoryBundle/Util/InterfaceTransferUtil.php`
  - `getSlaveToMasterTransfer()` — master-side orchestrator
  - `sendSlavetoMasterTransfer()` — slave-side serializer
  - `getSlaveToMasterTransferCurl()`, `downloadFile()`, `sendConfirmationToSourceServer()`
- `src/App/UserdirectoryBundle/Controller/InterfaceController.php` — HTTP endpoints
- `src/App/UserdirectoryBundle/Services/DoctrineListener.php` — queues entities into `interface_transferData`
- `src/App/UserdirectoryBundle/Entity/TransferData.php` — transfer queue ('Ready' -> 'Completed')

Auth: every request carries `X-Timestamp` and
`X-HMAC = hash_hmac('sha256', 'transres-api:'.timestamp, sha256(secretKey))`;
receiver verifies signature + 300s freshness window (401 on failure).

IDs: `sourceId = localId@slaveInstance` (e.g. `3@WCMEXT`);
`globalId = id@masterInstance` (e.g. `101@WCMINT`) — set on the master copy.

## 1. Component view

```mermaid
flowchart LR
    subgraph SLAVE["Public server (Slave)"]
        A[Project submitted<br/>state: irb_review<br/>or INQUIRY final_review]
        B[TransferData<br/>status='Ready']
        C[(user_document files<br/>private/Uploaded)]
        D{{sendSlavetoMasterTransfer}}
        E{{downloadTransferFileAction}}
        F{{confirmationMasterToSlaveAction}}
    end

    subgraph MASTER["Intranet server (Master)"]
        G[GET /get-transfer<br/>cron or transfer-manager]
        H{{getSlaveToMasterTransfer}}
        I{{deserializeObject<br/>+ downloadFile}}
        J[(transres_project<br/>+ user_document)]
        K{{sendConfirmationToSourceServer}}
    end

    A -- DoctrineListener postUpdate --> B
    G --> H
    H -- "POST /transfer-interface/slave-to-master-transfer<br/>+ X-HMAC/X-Timestamp" --> D
    B --> D
    D -- "JSON: project fields +<br/>file metadata (uniquename,sha256,size)" --> I
    I -- "GET /transfer-interface/download-file/{uniquename}<br/>+ X-HMAC/X-Timestamp" --> E
    C --> E
    E -- file bytes --> I
    I -- persist + sha256 verify --> J
    K -- "POST /transfer-interface/confirmation-master-to-slave<br/>+ X-HMAC/X-Timestamp" --> F
    H --> K
    F -- "status='Completed'" --> B
```

## 2. Sequence diagram

```mermaid
sequenceDiagram
    autonumber
    participant U as Submitter
    participant S as Slave (public)
    participant DBs as Slave DB
    participant M as Master (intranet)
    participant DBm as Master DB

    U->>S: Submit project
    S->>S: DoctrineListener postUpdate<br/>gate: state=='irb_review'<br/>or INQUIRY && 'final_review'
    S->>DBs: TransferData: className=Project,<br/>localId, status='Ready'

    Note over M: Trigger: cron / GET /get-transfer /<br/>transfer-manager button

    M->>M: flock var/project-sync.lock<br/>(skip run if already syncing)

    M->>S: POST /transfer-interface/slave-to-master-transfer<br/>X-HMAC + X-Timestamp
    S->>S: verifyTransferHmac (401 if bad/stale)
    S->>DBs: findAllTransferDataByClassname('Ready')
    loop each queued item
        S->>S: skip if entity deleted or<br/>state not transferable
    end
    S-->>M: JSON array: id,oid,sourceId,globalId,className,<br/>scalars+inquiry* fields, associations as names,<br/>docs as {uniquename, sha256, size}

    loop each jsonObject
        M->>DBm: findOneByGlobalId -> update, else create
        loop each file field (documents,<br/>irbApprovalLetters, humanTissueForms)
            M->>S: GET /transfer-interface/download-file/{uniquename}<br/>X-HMAC + X-Timestamp
            S-->>M: file bytes (or JSON 404 = permanent failure)
            M->>M: verify sha256 -> ok / transient / permanent
        end
        M->>DBm: persist+flush; set globalId=id@instanceId,<br/>sourceId, oid
        M->>M: event log "Project Transferred" + admin email
    end

    M->>S: POST /transfer-interface/confirmation-master-to-slave<br/>only items with ZERO transient failures<br/>X-HMAC + X-Timestamp
    S->>DBs: confirmed items: status='Ready'->'Completed'
    Note over S,DBs: Transient-failure items stay 'Ready'<br/>-> retried next sync
    M->>M: release lock; "Get transfer completed: ..."
```

## 3. Failure semantics

| Case | Result | Next sync |
|---|---|---|
| File downloads + sha256 OK | confirmed | not re-sent |
| Network/auth/route error (transient) | not confirmed, stays 'Ready' | retried |
| File absent on slave, JSON 404 (permanent) | confirmed + warning "skipped" | not re-sent |
| Entity deleted / non-transferable state | skipped in serializer | n/a |

## 4. Security

- `X-HMAC` = `hash_hmac('sha256', 'transres-api:'.ts, sha256(shared secretKey))`; 300 s window; all three endpoints verified (401 on failure); response signature also checked.
- File content never rides in the JSON payload — only `uniquename` + `sha256` + `size`; master pulls each file over HTTPS and re-hashes before attaching.
- `var/project-sync.lock` (`flock LOCK_EX|LOCK_NB`) prevents overlapping cron/manual runs.

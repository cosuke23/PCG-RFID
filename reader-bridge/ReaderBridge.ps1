# Starts the PCG RFID reader bridge. Run with start-reader-bridge.cmd (double-click).
#   -Port            port on 127.0.0.1 (must match READER_BRIDGE_URL in the Laravel .env)
#   -AllowedOrigins  comma-separated addresses of the Laravel app allowed to use the reader
#   -Reader          part of the reader name to prefer when several readers are plugged in
param(
    [int]$Port = 47800,
    [string]$AllowedOrigins = 'http://localhost:8000,http://127.0.0.1:8000,http://localhost:8001,http://127.0.0.1:8001',
    [string]$Reader = 'ACR122'
)

$ErrorActionPreference = 'Stop'
Add-Type -TypeDefinition (Get-Content -Raw -Path (Join-Path $PSScriptRoot 'ReaderBridge.cs'))
[PcgReaderBridge.Server]::Run($Port, $AllowedOrigins, $Reader)

<#
.SYNOPSIS
  Publish the hifibots-ai-agents master to BOTH remotes in one shot:
  SVN (WordPress.org, the live plugin) and git (GitHub public mirror).

.DESCRIPTION
  This folder is a dual-VCS working copy (.svn + .git). Run this after editing
  trunk/ and bumping the version, to push the same content to both places.

.EXAMPLE
  ./sync.ps1 -Message "3.0.6: fix chat launcher race condition"

.EXAMPLE
  # SVN only (skip GitHub), or GitHub only (skip SVN):
  ./sync.ps1 -Message "..." -SkipGit
  ./sync.ps1 -Message "..." -SkipSvn
#>
param(
  [Parameter(Mandatory = $true)][string]$Message,
  [switch]$SkipSvn,
  [switch]$SkipGit
)

$ErrorActionPreference = 'Stop'
Set-Location -Path $PSScriptRoot

Write-Host "== hifibots-ai-agents sync ==" -ForegroundColor Cyan
Write-Host "message: $Message"

if (-not $SkipSvn) {
  Write-Host "`n-- SVN commit (-> WordPress.org) --" -ForegroundColor Yellow
  svn add --force . --auto-props --parents --depth infinity -q 2>$null
  svn status
  svn commit -m $Message
  if ($LASTEXITCODE -ne 0) { throw "svn commit failed" }
  Write-Host "SVN published." -ForegroundColor Green
} else { Write-Host "(skipped SVN)" -ForegroundColor DarkGray }

if (-not $SkipGit) {
  Write-Host "`n-- git push (-> GitHub mirror) --" -ForegroundColor Yellow
  git add -A
  if (git status --porcelain) {
    git commit -m $Message
    if ($LASTEXITCODE -ne 0) { throw "git commit failed" }
  } else {
    Write-Host "(no git changes to commit)" -ForegroundColor DarkGray
  }
  git push origin master
  if ($LASTEXITCODE -ne 0) { throw "git push failed" }
  Write-Host "GitHub mirror updated." -ForegroundColor Green
} else { Write-Host "(skipped git)" -ForegroundColor DarkGray }

Write-Host "`nDone." -ForegroundColor Cyan

{{- define "cdn-control.fullname" -}}
{{- if contains .Chart.Name .Release.Name -}}
{{- .Release.Name | trunc 52 | trimSuffix "-" -}}
{{- else -}}
{{- printf "%s-%s" .Release.Name .Chart.Name | trunc 52 | trimSuffix "-" -}}
{{- end -}}
{{- end -}}

{{- define "cdn-control.labels" -}}
app.kubernetes.io/name: {{ .Chart.Name }}
app.kubernetes.io/instance: {{ .Release.Name }}
app.kubernetes.io/version: {{ .Chart.AppVersion | quote }}
app.kubernetes.io/managed-by: {{ .Release.Service }}
helm.sh/chart: {{ printf "%s-%s" .Chart.Name .Chart.Version | quote }}
{{- end -}}

{{- define "cdn-control.selector" -}}
app.kubernetes.io/name: {{ .Chart.Name }}
app.kubernetes.io/instance: {{ .Release.Name }}
{{- end -}}

{{- define "cdn-control.secretName" -}}
{{- default (include "cdn-control.fullname" .) .Values.existingSecret -}}
{{- end -}}

{{- define "cdn-control.pdnsUrl" -}}
{{- if .Values.powerdns.enabled -}}
{{- printf "http://%s-pdns-api:8081" (include "cdn-control.fullname" .) -}}
{{- else -}}
{{- required "powerdns.externalUrl is needed when powerdns.enabled=false" .Values.powerdns.externalUrl -}}
{{- end -}}
{{- end -}}

{{/* Environment shared by the web and the scheduler container. */}}
{{- define "cdn-control.env" -}}
- name: APP_URL
  value: {{ required "panelUrl is required" .Values.panelUrl | quote }}
- name: APP_KEY
  valueFrom: { secretKeyRef: { name: {{ include "cdn-control.secretName" . }}, key: app-key } }
- name: SESSION_SECURE_COOKIE
  value: {{ hasPrefix "https://" .Values.panelUrl | quote }}
- name: CDN_CONTROL_URL
  value: {{ .Values.panelUrl | quote }}
- name: CDN_ADMIN_EMAIL
  value: {{ .Values.admin.email | quote }}
- name: CDN_ADMIN_PASSWORD
  valueFrom: { secretKeyRef: { name: {{ include "cdn-control.secretName" . }}, key: admin-password } }
- name: CDN_REQUIRE_2FA
  value: {{ .Values.security.require2fa | quote }}
{{- with .Values.security.trustedProxies }}
- name: CDN_TRUSTED_PROXIES
  value: {{ . | quote }}
{{- end }}
- name: CDN_NAMESERVERS
  value: {{ join "," .Values.nameservers | quote }}
- name: CDN_PDNS_URL
  value: {{ include "cdn-control.pdnsUrl" . | quote }}
- name: CDN_PDNS_API_KEY
  valueFrom: { secretKeyRef: { name: {{ include "cdn-control.secretName" . }}, key: pdns-api-key } }
- name: CDN_GEOIP
  value: {{ .Values.powerdns.geoip.enabled | quote }}
{{- if eq .Values.database.type "pgsql" }}
- name: DB_CONNECTION
  value: pgsql
- name: DB_HOST
  value: {{ required "database.host is required for pgsql" .Values.database.host | quote }}
- name: DB_PORT
  value: {{ .Values.database.port | quote }}
- name: DB_DATABASE
  value: {{ .Values.database.name | quote }}
- name: DB_USERNAME
  value: {{ .Values.database.username | quote }}
- name: DB_PASSWORD
  valueFrom: { secretKeyRef: { name: {{ include "cdn-control.secretName" . }}, key: db-password } }
{{- end }}
{{- end -}}

{{- define "cdn-control.containerSecurity" -}}
allowPrivilegeEscalation: false
readOnlyRootFilesystem: true
capabilities:
  drop: [ALL]
{{- end -}}

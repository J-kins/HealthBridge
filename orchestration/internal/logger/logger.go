package logger

import (
	"encoding/json"
	"fmt"
	"strings"
	"time"
)

type Logger struct {
	level string
}

func New(level string) *Logger {
	if level == "" {
		level = "info"
	}
	return &Logger{level: strings.ToLower(level)}
}

func (l *Logger) Info(message string, fields map[string]any) {
	l.log("info", message, fields)
}

func (l *Logger) Error(message string, fields map[string]any) {
	l.log("error", message, fields)
}

func (l *Logger) log(level, message string, fields map[string]any) {
	if fields == nil {
		fields = map[string]any{}
	}
	redact(fields)
	payload := map[string]any{"ts": time.Now().UTC().Format(time.RFC3339), "level": level, "msg": message, "fields": fields}
	b, _ := json.Marshal(payload)
	fmt.Println(string(b))
}

func redact(fields map[string]any) {
	sensitive := []string{"password", "token", "secret", "api_key"}
	for k, v := range fields {
		lower := strings.ToLower(k)
		for _, s := range sensitive {
			if strings.Contains(lower, s) {
				fields[k] = "[REDACTED]"
				break
			}
		}
		if sub, ok := v.(map[string]any); ok {
			redact(sub)
		}
	}
}

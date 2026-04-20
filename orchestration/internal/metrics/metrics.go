package metrics

import "net/http"

func Handler(w http.ResponseWriter, _ *http.Request) {
	w.Header().Set("Content-Type", "text/plain; version=0.0.4")
	_, _ = w.Write([]byte("# HELP orchestrator_tasks_total Total tasks processed\n"))
	_, _ = w.Write([]byte("# TYPE orchestrator_tasks_total counter\n"))
	_, _ = w.Write([]byte("orchestrator_tasks_total 0\n"))
}

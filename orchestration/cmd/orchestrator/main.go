package main

import (
	"flag"
	"fmt"
	"log"
	"net"
	"net/http"
	"os"
	"os/exec"
	"os/signal"
	"path/filepath"
	"strings"
	"syscall"
	"time"

	"healthbridge/orchestration/internal/config"
	"healthbridge/orchestration/internal/health"
	"healthbridge/orchestration/internal/logger"
	"healthbridge/orchestration/internal/metrics"
)

func main() {
	if len(os.Args) > 1 && os.Args[1] == "start" {
		if err := runLocalStack(); err != nil {
			log.Fatal(err)
		}
		return
	}

	envDir := flag.String("env-dir", "./env", "path to env directory")
	dockerDir := flag.String("docker-dir", "./docker", "path to docker directory")
	addr := flag.String("listen", ":9090", "api listen address")
	flag.Parse()

	if v := os.Getenv("ORCH_ENV_DIR"); v != "" {
		*envDir = v
	}
	if v := os.Getenv("ORCH_DOCKER_DIR"); v != "" {
		*dockerDir = v
	}

	cfg, err := config.Load(*envDir)
	if err != nil {
		log.Fatalf("load config: %v", err)
	}

	lg := logger.New(cfg.LogLevel)
	lg.Info("orchestrator_starting", map[string]any{"env_dir": *envDir, "docker_dir": *dockerDir, "worker_pool": cfg.WorkerPoolSize})

	mux := http.NewServeMux()
	mux.HandleFunc("/health", health.Handler)
	mux.HandleFunc("/metrics", metrics.Handler)
	mux.HandleFunc("/api/v1/status", func(w http.ResponseWriter, _ *http.Request) {
		w.Header().Set("Content-Type", "application/json")
		_, _ = fmt.Fprintf(w, `{"service":"orchestrator","status":"running","env":"%s"}`+"\n", cfg.Environment)
	})

	lg.Info("orchestrator_ready", map[string]any{"listen": *addr})
	if err := http.ListenAndServe(*addr, mux); err != nil {
		log.Fatal(err)
	}
}

func runLocalStack() error {
	projectRoot, err := resolveProjectRoot()
	if err != nil {
		return err
	}

	bootstrapStatus := bootstrap(projectRoot)

	backendPort, err := firstAvailablePort("127.0.0.1", 8010, 20)
	if err != nil {
		return fmt.Errorf("resolve backend port: %w", err)
	}
	frontendPort, err := firstAvailablePort("127.0.0.1", 3010, 20)
	if err != nil {
		return fmt.Errorf("resolve frontend port: %w", err)
	}

	backendAddr := fmt.Sprintf("127.0.0.1:%d", backendPort)
	backend := exec.Command("php", "-S", backendAddr, "-t", "backend")
	backend.Dir = projectRoot
	backend.Stdout = os.Stdout
	backend.Stderr = os.Stderr
	backend.Stdin = os.Stdin

	frontend := exec.Command("python3", "-m", "http.server", fmt.Sprintf("%d", frontendPort), "--bind", "127.0.0.1", "--directory", "frontend")
	frontend.Dir = projectRoot
	frontend.Stdout = os.Stdout
	frontend.Stderr = os.Stderr
	frontend.Stdin = os.Stdin

	if err := startManagedProcess("backend", backend); err != nil {
		return err
	}
	if err := startManagedProcess("frontend", frontend); err != nil {
		_ = backend.Process.Kill()
		return err
	}

	fmt.Printf("started backend (pid=%d)\n", backend.Process.Pid)
	fmt.Printf("started frontend (pid=%d)\n", frontend.Process.Pid)
	fmt.Println("HealthBridge is running:")
	fmt.Printf("  Backend:  http://127.0.0.1:%d\n", backendPort)
	fmt.Printf("  Frontend: http://127.0.0.1:%d\n", frontendPort)
	fmt.Println("Startup summary:")
	fmt.Printf("  Docker deps: %s\n", bootstrapStatus.docker)
	fmt.Printf("  Composer deps: %s\n", bootstrapStatus.composer)
	fmt.Printf("  Node deps: %s\n", bootstrapStatus.node)
	fmt.Printf("  API base hint: http://127.0.0.1:%d/index.php/api\n", backendPort)
	fmt.Println("Press Ctrl+C to stop both services.")

	sigCh := make(chan os.Signal, 1)
	signal.Notify(sigCh, syscall.SIGINT, syscall.SIGTERM)
	<-sigCh

	fmt.Println("\nshutting down...")
	_ = backend.Process.Signal(syscall.SIGTERM)
	_ = frontend.Process.Signal(syscall.SIGTERM)
	_, _ = backend.Process.Wait()
	_, _ = frontend.Process.Wait()
	return nil
}

type bootstrapResult struct {
	docker   string
	composer string
	node     string
}

func bootstrap(projectRoot string) bootstrapResult {
	fmt.Println("running bootstrap setup...")
	result := bootstrapResult{
		docker:   "skipped",
		composer: "skipped",
		node:     "skipped",
	}

	ensureFileFromExample(
		filepath.Join(projectRoot, ".env"),
		filepath.Join(projectRoot, ".env.example"),
	)
	ensureFileFromExample(
		filepath.Join(projectRoot, "docker", ".env"),
		filepath.Join(projectRoot, "docker", ".env.example"),
	)

	if commandExists("docker") && pathExists(filepath.Join(projectRoot, "docker", "docker-compose.yml")) {
		fmt.Println("starting Docker dependencies (db, redis, nats)...")
		if err := ensureDockerDependencies(projectRoot); err != nil {
			result.docker = fmt.Sprintf("failed (%v)", err)
		} else {
			result.docker = "running"
		}
	} else {
		fmt.Println("docker not available, skipping Docker dependency startup")
		result.docker = "unavailable"
	}

	if commandExists("composer") && pathExists(filepath.Join(projectRoot, "composer.json")) && !pathExists(filepath.Join(projectRoot, "vendor")) {
		fmt.Println("installing PHP dependencies...")
		if err := runBestEffort(projectRoot, "composer", "install"); err != nil {
			result.composer = fmt.Sprintf("failed (%v)", err)
		} else {
			result.composer = "installed"
		}
	} else if commandExists("composer") && pathExists(filepath.Join(projectRoot, "vendor")) {
		result.composer = "already-installed"
	} else {
		result.composer = "unavailable"
	}

	if commandExists("npm") && pathExists(filepath.Join(projectRoot, "package.json")) && !pathExists(filepath.Join(projectRoot, "node_modules")) {
		fmt.Println("installing Node dependencies...")
		if err := runBestEffort(projectRoot, "npm", "install"); err != nil {
			result.node = fmt.Sprintf("failed (%v)", err)
		} else {
			result.node = "installed"
		}
	} else if commandExists("npm") && pathExists(filepath.Join(projectRoot, "node_modules")) {
		result.node = "already-installed"
	} else {
		result.node = "unavailable"
	}

	return result
}

func ensureFileFromExample(target, example string) {
	if pathExists(target) || !pathExists(example) {
		return
	}

	b, err := os.ReadFile(example)
	if err != nil {
		fmt.Printf("warn: could not read %s: %v\n", example, err)
		return
	}

	if err := os.WriteFile(target, b, 0644); err != nil {
		fmt.Printf("warn: could not write %s: %v\n", target, err)
		return
	}
	fmt.Printf("created %s from example\n", target)
}

func commandExists(name string) bool {
	_, err := exec.LookPath(name)
	return err == nil
}

func runBestEffort(dir, command string, args ...string) error {
	cmd := exec.Command(command, args...)
	cmd.Dir = dir
	cmd.Stdout = os.Stdout
	cmd.Stderr = os.Stderr
	if err := cmd.Run(); err != nil {
		fmt.Printf("warn: %s %v failed: %v\n", command, args, err)
		return err
	}
	return nil
}

func startManagedProcess(label string, cmd *exec.Cmd) error {
	if err := cmd.Start(); err != nil {
		return fmt.Errorf("start %s: %w", label, err)
	}

	time.Sleep(500 * time.Millisecond)
	if cmd.Process == nil {
		return fmt.Errorf("%s process did not initialize", label)
	}

	if err := cmd.Process.Signal(syscall.Signal(0)); err != nil {
		return fmt.Errorf("%s exited early: %w", label, err)
	}

	return nil
}

func ensureDockerDependencies(projectRoot string) error {
	services := []struct {
		service   string
		container string
	}{
		{service: "db", container: "healthbridge-db"},
		{service: "redis", container: "healthbridge-redis"},
		{service: "nats", container: "healthbridge-nats"},
	}

	for _, svc := range services {
		if dockerContainerRunning(svc.container) {
			continue
		}

		if dockerContainerExists(svc.container) {
			if err := runBestEffort(projectRoot, "docker", "start", svc.container); err != nil {
				return err
			}
			continue
		}

		if err := runBestEffort(projectRoot, "docker", "compose", "-f", "docker/docker-compose.yml", "up", "-d", svc.service); err != nil {
			return err
		}
	}

	return nil
}

func dockerContainerRunning(name string) bool {
	output, err := exec.Command("docker", "ps", "--filter", fmt.Sprintf("name=^/%s$", name), "--format", "{{.Names}}").Output()
	if err != nil {
		return false
	}
	return strings.TrimSpace(string(output)) == name
}

func dockerContainerExists(name string) bool {
	output, err := exec.Command("docker", "ps", "-a", "--filter", fmt.Sprintf("name=^/%s$", name), "--format", "{{.Names}}").Output()
	if err != nil {
		return false
	}
	return strings.TrimSpace(string(output)) == name
}

func resolveProjectRoot() (string, error) {
	cwd, err := os.Getwd()
	if err != nil {
		return "", fmt.Errorf("get cwd: %w", err)
	}

	candidates := []string{
		cwd,
		filepath.Clean(filepath.Join(cwd, "..")),
	}

	for _, dir := range candidates {
		backendPath := filepath.Join(dir, "backend")
		frontendPath := filepath.Join(dir, "frontend")
		if pathExists(backendPath) && pathExists(frontendPath) {
			return dir, nil
		}
	}

	return "", fmt.Errorf("could not locate project root containing backend/ and frontend/ from %s", cwd)
}

func pathExists(path string) bool {
	_, err := os.Stat(path)
	return err == nil
}

func firstAvailablePort(host string, start, attempts int) (int, error) {
	for i := 0; i < attempts; i++ {
		port := start + i
		ln, err := net.Listen("tcp", fmt.Sprintf("%s:%d", host, port))
		if err != nil {
			continue
		}
		_ = ln.Close()
		return port, nil
	}
	return 0, fmt.Errorf("no available port found from %d to %d", start, start+attempts-1)
}

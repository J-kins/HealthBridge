package config

import (
	"fmt"
	"os"
	"path/filepath"

	"gopkg.in/yaml.v3"
)

type Config struct {
	Environment    string `yaml:"environment"`
	LogLevel       string `yaml:"log_level"`
	WorkerPoolSize int    `yaml:"worker_pool_size"`
	DefaultTimeout string `yaml:"default_timeout"`
	QueueURL       string `yaml:"queue_url"`
	StateStoreURL  string `yaml:"state_store_url"`
	DockerSockPath string `yaml:"docker_socket_path"`
}

func Load(envDir string) (*Config, error) {
	path := filepath.Join(envDir, "orchestrator.yaml")
	b, err := os.ReadFile(path)
	if err != nil {
		return nil, fmt.Errorf("read %s: %w", path, err)
	}

	var cfg Config
	if err := yaml.Unmarshal(b, &cfg); err != nil {
		return nil, fmt.Errorf("parse %s: %w", path, err)
	}
	if cfg.WorkerPoolSize <= 0 {
		cfg.WorkerPoolSize = 2
	}
	if cfg.LogLevel == "" {
		cfg.LogLevel = "info"
	}
	if cfg.Environment == "" {
		cfg.Environment = "development"
	}
	return &cfg, nil
}

package main

import (
	"flag"
	"fmt"
	"time"
)

func main() {
	orchestrator := flag.String("orchestrator", "http://localhost:9090", "orchestrator url")
	workerID := flag.String("id", "worker-1", "worker id")
	flag.Parse()

	fmt.Printf("worker %s started, registered with %s\n", *workerID, *orchestrator)
	for {
		fmt.Printf("worker %s heartbeat %s\n", *workerID, time.Now().Format(time.RFC3339))
		time.Sleep(15 * time.Second)
	}
}

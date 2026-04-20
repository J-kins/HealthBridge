package main

import (
	"flag"
	"fmt"
)

func main() {
	command := flag.String("command", "list tasks", "command to run")
	flag.Parse()
	fmt.Printf("orchestrator cli executed: %s\n", *command)
}

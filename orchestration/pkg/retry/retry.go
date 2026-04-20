package retry

import "time"

type Policy struct {
	MaxAttempts int
	BaseDelay   time.Duration
}

package workflow

type Definition struct {
	Name  string `yaml:"name"`
	Tasks []Task `yaml:"tasks"`
}

type Task struct {
	ID      string   `yaml:"id"`
	Depends []string `yaml:"depends_on"`
}

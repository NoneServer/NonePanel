package ops

import (
	"strings"
	"testing"
)

func TestCloudAPIError(t *testing.T) {
	g := []byte("{\n  \"error\": {\n    \"code\": 403,\n    \"message\": \"Google Drive API has not been used in project 123 before or it is disabled.\",\n    \"errors\": [{\"reason\": \"accessNotConfigured\"}],\n    \"status\": \"PERMISSION_DENIED\"\n  }\n}")
	if e := cloudAPIError(403, g).Error(); !strings.Contains(e, "Google Drive API kapalı") {
		t.Fatal(e)
	}
	m := []byte(`{"error":{"code":"accessDenied","message":"Access denied"}}`)
	if e := cloudAPIError(403, m).Error(); !strings.Contains(e, "Access denied") {
		t.Fatal(e)
	}
}

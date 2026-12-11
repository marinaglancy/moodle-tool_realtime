@tool @tool_realtime @realtimeplugin @realtimeplugin_centrifugo @javascript
Feature: Import Centrifugo settings from configuration
  As an admin
  I want to import Centrifugo settings from configuration files
  So that I can quickly set up the plugin

  Background:
    Given the following config values are set as admin:
      | name    | value      | plugin        |
      | enabled | centrifugo | tool_realtime |
    And I log in as "admin"
    And I navigate to "Plugins > Admin tools > Real time events > Centrifugo" in site administration

  Scenario: Import invalid configuration shows error
    When I click on "Import settings" "button"
    And I set the field "centrifugo-import-textarea" to "this is not a valid config"
    And I click on "Import settings" "button" in the "Import settings" "dialogue"
    Then I should see "Could not parse the configuration." in the "Import settings" "dialogue"
    And I click on "Cancel" "button" in the "Import settings" "dialogue"

  Scenario: Import from Centrifugo JSON configuration
    When I import centrifugo settings from "centrifugo.json" fixture
    And I press "Save changes"
    Then the field "HTTP API key" matches value "cfgo-http-api-key"
    And the field "Token HMAC secret" matches value "cfgo-hmac-secret-key"

  Scenario: Import from Railway JSON variables
    When I import centrifugo settings from "railway.json" fixture
    And I press "Save changes"
    Then the field "HTTP API key" matches value "rail-http-api-key"
    And the field "Token HMAC secret" matches value "rail-hmac-secret-key"
    And the field "Host" matches value "rail-centrifugo.example.com:8000"

  Scenario: Import from Railway .env format
    When I import centrifugo settings from "railway.env" fixture
    And I press "Save changes"
    Then the field "HTTP API key" matches value "env-http-api-key"
    And the field "Token HMAC secret" matches value "env-hmac-secret-key"

  Scenario: The settings link to the test page while Centrifugo is enabled
    Then "Test settings" "link" should exist in the "region-main" "region"
    And the following config values are set as admin:
      | name    | value   | plugin        |
      | enabled | phppoll | tool_realtime |
    And I reload the page
    And "Test settings" "link" should not exist in the "region-main" "region"

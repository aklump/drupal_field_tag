## Blockers

## Critical

* I had another developer working on this module for quite a while and he gave up and decided it wasn't worth the effort. I believe the premise of this module is solid and I'd like to save it, but it can't be trusted right now and it's currently on two or three production sites.

It's never been released to the public. Like it's only been used within my shop, but I want to give you a crack at it and see what you can do, an overhaul, a rebuild, a ground up without losing any functionality.

* The biggest issue is the fragility of it and the data corruption problem. At the same time, I want the architecture to be Evaluate and improved, or I want to know that this module should be given up and then we need an off-ramp for the existing users, which only total about three.

- [ ] I want you to do your work on a feature branch, not on main.

- [ ] There's a branch in here called *fec*.  Evaluate and figure out what the heck that's all about. I think it stands for front end components, but I don't know how it relates to this module, what's in there, and if we need to save that branch or not.

* You need a Drupal site where this is installed to run tests, so use /Users/aklump/Code/Projects/GlobalOnenessProject/GlobalOnenessProject/site/app (https://globalonenessproject.local.loft/)

here is the way you can do those tests. You don't need to worry this is a development site, so you can make changes to the database, no problem. There's nothing to fear about breaking.
```
☁  app [aaron-klump--feature--fix-field-tags] pwd
/Users/aklump/Code/Projects/GlobalOnenessProject/GlobalOnenessProject/site/app
☁  app [aaron-klump--feature--fix-field-tags] bin/run-phpunit-tests.sh --filter=field_tag
```

- find and fix, "In some scenarios, yet to be fully nailed down, data loss can occur. Field tags get lost or written to the wrong paragraphs or something. Something makes it so this module can't be trusted."
* this comment might help "The tags need to be saved related to the paragraph id, not the field delta, and they have to get attached on entity load, field attach hook, I think."
* On the other hand, the idea of this module is solid, but the implication might be built on the wrong approach. So I'm totally open to new ways of achieving the same goal.
- [ ] Raise the minimum PHP to 8.2.
- [ ] Add significant test coverage using Drupal standard practices.
- [ ] improve the knowledge documentation and make sure it's comprehensive and easy to read.
* There are two repositories.
As you can see, the field tag module in this Drupal website for Global Oneness project is simlinked to a local repository for field tag. That's because you're going to be developing on the field tag module which is being used by the Global Oneness project. So your commits for the most part should be in the field tag module, I would think. 

## Normal

## Backlog

## Notes
